<?php

namespace Modules\Profiles\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Integrations\Orcid\OrcidUnavailable;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Support\DocumentLines;
use Modules\Profiles\Support\ProfileSections;

/**
 * Fills a profile from a résumé, LinkedIn's PDF or an ORCID record. A file is read
 * once and deleted at once: neither the file nor what we found in it is stored or
 * logged. What we found goes to the member, who checks it and sends back
 * what they want to keep.
 *
 * @phpstan-import-type Item from ResumeReader
 */
class ResumeImport
{
    public const MAX_KB = 5 * 1024;

    public const SECTIONS = ['affiliations', 'experience', 'qualifications', 'certifications', 'awards', 'memberships', 'links'];

    private const PER_SECTION = 50;

    public function __construct(
        private readonly ResumeReader $reader,
        private readonly OrcidReader $orcidReader,
        private readonly OrcidClient $orcid,
        private readonly VirusScanner $scanner,
        private readonly RorDirectory $ror,
        private readonly ProfileItems $items,
        private readonly ProfileDuplicates $duplicates,
        private readonly ProfileInterests $interests,
        private readonly ProfileCompleteness $completeness,
    ) {}

    /** @return array{basics: array<string, string>, interests: list<string>, items: list<array<string, mixed>>} */
    public function read(UploadedFile $file, IndividualProfile $profile): array
    {
        $path = (string) $file->getRealPath();
        try {
            if ($this->scanner->scan((string) file_get_contents($path)) === ScanResult::Infected) {
                throw ValidationException::withMessages(['file' => 'Our virus scanner refused this file.']);
            }
            $lines = $file->getMimeType() === 'application/pdf' ? DocumentLines::pdf((string) file_get_contents($path)) : DocumentLines::word($path);
            $found = $this->reader->read($lines);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Only the kind of problem: messages of the parser can hold text of the file.
            Log::info('A résumé could not be read', ['error' => $e::class]);
            $lines = [];
            $found = ['basics' => [], 'interests' => [], 'items' => []];
        } finally {
            @unlink($path);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['file' => 'We could not read any text in this file. It may be a scan or protected by a password. Try a Word file or another PDF.']);
        }
        if ($found['basics'] === [] && $found['interests'] === [] && $found['items'] === []) {
            throw ValidationException::withMessages(['file' => 'We could read the file, but did not recognise any jobs or degrees. You can add them yourself in Edit profile.']);
        }

        return $this->prepare($found, $profile);
    }

    /** The iD this member proved at ORCID, if they can use it here. */
    public function orcidOf(int $userId): ?string
    {
        return $this->orcid->isEnabled() ? ProfileLink::query()->where('user_id', $userId)->where('type', 'orcid')->where('status', 'verified')->value('value') : null;
    }

    /** @return array{basics: array<string, string>, interests: list<string>, items: list<array<string, mixed>>} */
    public function readOrcid(IndividualProfile $profile): array
    {
        $orcid = $this->orcidOf($profile->user_id) ?? throw ValidationException::withMessages(['orcid' => 'Connect your ORCID iD first, under Settings → Account.']);
        try {
            $found = $this->orcidReader->read($this->orcid->publicRecord($orcid));
        } catch (OrcidUnavailable $e) {
            Log::warning('ORCID record: '.$e->getMessage());
            throw ValidationException::withMessages(['orcid' => 'ORCID did not answer. Please try again in a few minutes.']);
        }
        if ($found['basics'] === [] && $found['interests'] === [] && $found['items'] === []) {
            throw ValidationException::withMessages(['orcid' => 'The public part of your ORCID record has no jobs, education or keywords. ORCID only shows us what is visible to everyone.']);
        }

        return $this->prepare($found, $profile);
    }

    /**
     * Links institutions, and flags what looks like a duplicate.
     *
     * @param  array{basics: array<string, string>, interests: list<string>, items: list<Item>}  $found
     * @return array{basics: array<string, string>, interests: list<string>, items: list<array<string, mixed>>}
     */
    private function prepare(array $found, IndividualProfile $profile): array
    {
        return [
            'basics' => $found['basics'],
            'interests' => array_values(array_udiff($found['interests'], $this->interests->of($profile->user_id), 'strcasecmp')),
            'items' => $this->duplicates->flag($profile->user_id, array_map($this->withInstitution(...), array_slice($found['items'], 0, 100)), self::SECTIONS),
        ];
    }

    /**
     * Saves what the member accepted: everything, or nothing when an entry has a mistake.
     *
     * @param  array<string, mixed>  $basics
     * @param  list<string>  $interests
     * @param  array<int|string, array{section: string, data?: array<string, mixed>}>  $items
     */
    public function save(IndividualProfile $profile, array $basics, array $interests, array $items): int
    {
        $userId = $profile->user_id;

        DB::transaction(function () use ($profile, $basics, $interests, $items, $userId) {
            $errors = [];
            foreach ($items as $i => $row) {
                $section = $row['section'];
                $model = ProfileSections::model($section);
                $item = new $model;
                $item->user_id = $userId;
                $check = Validator::make($row['data'] ?? [], $this->items->rules($section, $item), [], $this->items->attributes($section));
                if ($check->fails()) {
                    foreach ($check->errors()->messages() as $field => $messages) {
                        $errors["items.{$i}.{$field}"] = $messages;
                    }

                    continue;
                }
                if ($model::query()->where('user_id', $userId)->count() >= self::PER_SECTION) {
                    $errors["items.{$i}.entry"] = 'Too many entries in this section.';

                    continue;
                }
                $this->items->fill($item, $section, $check->validated())->save();
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $profile->update($basics);
            if ($interests !== []) {
                $this->interests->save($userId, array_slice([...$this->interests->of($userId), ...$interests], 0, ProfileInterests::MAX));
            }
        });
        $this->completeness->refresh($profile);

        return count($items);
    }

    /**
     * Links an institution when exactly one in ROR has this name.
     *
     * @param  Item  $item
     * @return Item
     */
    private function withInstitution(array $item): array
    {
        foreach (['organization', 'institution'] as $field) {
            $name = $item['data'][$field]['name'] ?? '';
            // ORCID can give the ROR ID itself. Ours must know it, or the name is used.
            $id = $item['data'][$field]['ror_id'] ?? null;
            if ($id !== null && $this->ror->find($id)?->status === 'active') {
                continue;
            }
            if (isset($item['data'][$field])) {
                $item['data'][$field]['ror_id'] = null;
            }
            if ($name !== '' && ($record = $this->ror->named($name)) !== null) {
                $item['data'][$field] = ['ulid' => null, 'ror_id' => $record->ror_id, 'name' => $record->name];
            }
        }

        return $item;
    }
}
