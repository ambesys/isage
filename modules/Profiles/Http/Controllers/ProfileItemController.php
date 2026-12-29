<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Services\SignInWays;
use Modules\Profiles\Events\ProfileItemChanged;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileItems;
use Modules\Profiles\Support\ProfileSections;

/**
 * Adds, changes and removes entries of repeatable profile sections (/app/profile/{section}).
 * The pages with their forms are the tabs of ProfileController.
 * Items are always scoped to the authenticated member: another member's item
 * ULID resolves to 404, never to a permission error that confirms it exists.
 */
class ProfileItemController
{
    public function __construct(
        private readonly ProfileItems $items,
        private readonly ProfileCompleteness $completeness,
        private readonly SignInWays $ways,
    ) {}

    public function store(Request $request, string $section): RedirectResponse
    {
        $this->assertSection($section);
        $model = ProfileSections::model($section);

        abort_if($model::query()->where('user_id', $request->user()->id)->count() >= 50, 422, 'Too many entries in this section.');

        $item = new $model;
        $item->user_id = $request->user()->id;
        $data = $request->validate($this->items->rules($section, $item), [], $this->items->attributes($section));
        $this->items->fill($item, $section, $data)->save();
        $this->refresh($request);

        return back()->with('success', ProfileSections::items()[$section]['label'].' added.');
    }

    public function update(Request $request, string $section, string $ulid): RedirectResponse
    {
        $item = $this->ownItem($request, $section, $ulid);
        $data = $request->validate($this->items->rules($section, $item), [], $this->items->attributes($section));
        $save = function () use ($request, $item, $section, $data): void {
            // Locked, so that nobody can ask for a check of the old text meanwhile.
            $locked = $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());
            $changed = $this->items->changesMeaning($this->items->fill($locked, $section, $data));
            if ($locked instanceof ProfileLink && $locked->opensAccount() && $locked->isDirty(['type', 'value'])) {
                $this->ways->keepOneBesides($request->user(), 'orcid');
            }
            $locked->save();
            if ($changed) {
                event(new ProfileItemChanged($locked));
            }
        };
        try {
            DB::transaction($save, 3);
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->refresh($request);

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, string $section, string $ulid): RedirectResponse
    {
        $item = $this->ownItem($request, $section, $ulid);
        try {
            DB::transaction(function () use ($request, $item): void {
                if ($item instanceof ProfileLink && $item->opensAccount()) {
                    $this->ways->keepOneBesides($request->user(), 'orcid');
                }
                $item->delete();
            }, 3);
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->refresh($request);

        return back()->with('success', 'Removed.');
    }

    private function ownItem(Request $request, string $section, string $ulid): ProfileItem
    {
        $this->assertSection($section);
        $model = ProfileSections::model($section);

        return $model::query()->where('ulid', $ulid)->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function assertSection(string $section): void
    {
        abort_unless(ProfileSections::isItemSection($section), 404);
    }

    private function refresh(Request $request): void
    {
        $profile = IndividualProfile::query()->where('user_id', $request->user()->id)->first();
        if ($profile) {
            $this->completeness->refresh($profile);
        }
    }
}
