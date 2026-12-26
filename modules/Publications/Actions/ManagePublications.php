<?php

namespace Modules\Publications\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Integrations\Registries\PublicationRegistry;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Support\Doi;
use Modules\Platform\Services\Audit;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationAuthor;
use Modules\Publications\Models\PublicationClaim;

/**
 * Members put publications on their own profile. The details come from the
 * registry again when saving, never from the browser. The member says which
 * author they are; a matching name decides nothing.
 */
class ManagePublications
{
    public const MAX_PER_MEMBER = 1000;

    public function __construct(private readonly PublicationRegistry $registry, private readonly Audit $audit) {}

    /** @param string $name the name the member chose, to notice a list that changed meanwhile */
    public function add(User $user, string $input, int $position, string $name): PublicationClaim
    {
        $doi = Doi::normalise($input) ?? $this->fail('This does not look like a DOI.');
        try {
            $record = $this->registry->find($doi) ?? $this->fail('We could not find a publication with this DOI.');
        } catch (RegistryUnavailable) {
            $this->fail('The registry did not answer. Please try again in a few minutes.');
        }
        if (PublicationClaim::query()->where('user_id', $user->id)->count() >= self::MAX_PER_MEMBER) {
            $this->fail('You have reached the limit of '.self::MAX_PER_MEMBER.' publications.');
        }

        try {
            return $this->save($user, $record, $position, $name);
        } catch (UniqueConstraintViolationException) {
            return $this->save($user, $record, $position, $name); // a co-author added it at the same moment
        }
    }

    public function remove(User $user, PublicationClaim $claim): void
    {
        DB::transaction(function () use ($user, $claim): void {
            $publication = Publication::query()->lockForUpdate()->findOrFail($claim->publication_id);
            $claim->delete();
            $this->audit->record('publication.removed', $publication, ['doi' => $publication->doi], $user->id);

            // A record that no member lists has no purpose here.
            if (! $publication->claims()->exists()) {
                $publication->delete();
            }
        });
    }

    /** @param array<string, mixed> $record */
    private function save(User $user, array $record, int $position, string $name): PublicationClaim
    {
        return DB::transaction(function () use ($user, $record, $position, $name): PublicationClaim {
            $details = collect($record)->except(['authors', 'role'])->all() + ['slug' => Str::slug(Str::words($record['title'], 12, '')) ?: 'publication', 'synced_at' => now()];
            $publication = Publication::query()->where('doi', $record['doi'])->lockForUpdate()->first();

            if ($publication === null) {
                $publication = Publication::query()->create($details + ['role' => $record['role']]);
                foreach (array_chunk($record['authors'], 200, true) as $chunk) {
                    PublicationAuthor::query()->insert(array_map(fn (array $author, int $n) => ['publication_id' => $publication->id, 'position' => $n] + $author, $chunk, array_keys($chunk)));
                }
            } else {
                // The author list stays, because claims point into it.
                $publication->update($details);
            }

            $author = $publication->authors()->where('position', $position)->where('name', $name)->first()
                ?? $this->fail('Choose your name in the author list.');
            if ($publication->claims()->where('user_id', $user->id)->exists()) {
                $this->fail('This publication is already on your profile.');
            }

            $claim = PublicationClaim::query()->create(['publication_id' => $publication->id, 'publication_author_id' => $author->id, 'user_id' => $user->id]);
            $this->audit->record('publication.added', $publication, ['doi' => $publication->doi, 'author' => $position], $user->id);

            return $claim;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['doi' => $message]);
    }
}
