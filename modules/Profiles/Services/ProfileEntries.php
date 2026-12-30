<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Exceptions\LastWayToSignIn;
use Modules\Identity\Models\User;
use Modules\Identity\Services\SignInWays;
use Modules\Profiles\Events\ProfileItemChanged;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Support\ProfileSections;

/**
 * Adds, changes and removes entries of the repeatable profile sections, for the
 * member and for staff who correct a profile on request. The rules are the same.
 * Entries are always looked up within one member's own.
 */
class ProfileEntries
{
    public function __construct(
        private readonly ProfileItems $items,
        private readonly ProfileCompleteness $completeness,
        private readonly SignInWays $ways,
    ) {}

    /** @param array<string, mixed> $input */
    public function add(User $owner, string $section, array $input): void
    {
        $this->assertSection($section);
        $model = ProfileSections::model($section);
        abort_if($model::query()->where('user_id', $owner->id)->count() >= 50, 422, 'Too many entries in this section.');

        $item = new $model;
        $item->user_id = $owner->id;
        $this->items->fill($item, $section, $this->validate($item, $section, $input))->save();
        $this->refresh($owner);
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws LastWayToSignIn
     */
    public function change(User $owner, string $section, string $ulid, array $input, ?User $staff = null): void
    {
        $item = $this->find($owner, $section, $ulid);
        $this->guardProven($item, $staff);
        $data = $this->validate($item, $section, $input);

        DB::transaction(function () use ($owner, $item, $section, $data, $staff): void {
            // Locked, so that nobody can ask for a check of the old text meanwhile.
            $locked = $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());
            $changed = $this->items->changesMeaning($this->items->fill($locked, $section, $data));
            if ($locked instanceof ProfileLink && $locked->opensAccount() && $locked->isDirty(['type', 'value'])) {
                $this->ways->keepOneBesides($owner, 'orcid');
            }
            $locked->save();
            if ($changed) {
                event(new ProfileItemChanged($locked, $staff?->id));
            }
        }, 3);
        $this->refresh($owner);
    }

    /** @throws LastWayToSignIn */
    public function remove(User $owner, string $section, string $ulid, ?User $staff = null): void
    {
        $item = $this->find($owner, $section, $ulid);
        $this->guardProven($item, $staff);

        DB::transaction(function () use ($owner, $item): void {
            if ($item instanceof ProfileLink && $item->opensAccount()) {
                $this->ways->keepOneBesides($owner, 'orcid');
            }
            $item->delete();
        }, 3);
        $this->refresh($owner);
    }

    /** Only the member can prove an iD, and it may open their account. */
    private function guardProven(ProfileItem $item, ?User $staff): void
    {
        if ($staff !== null && $item instanceof ProfileLink && $item->opensAccount()) {
            throw ValidationException::withMessages(['entry' => 'The member proved this ORCID iD by signing in at ORCID. Only they can change or remove it.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(ProfileItem $item, string $section, array $input): array
    {
        return Validator::make($input, $this->items->rules($section, $item), [], $this->items->attributes($section))->validate();
    }

    private function find(User $owner, string $section, string $ulid): ProfileItem
    {
        $this->assertSection($section);

        return ProfileSections::model($section)::query()->where('ulid', $ulid)->where('user_id', $owner->id)->firstOrFail();
    }

    private function assertSection(string $section): void
    {
        abort_unless(ProfileSections::isItemSection($section), 404);
    }

    private function refresh(User $owner): void
    {
        $profile = IndividualProfile::query()->where('user_id', $owner->id)->first();
        if ($profile) {
            $this->completeness->refresh($profile);
        }
    }
}
