<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileItems;
use Modules\Profiles\Services\ProfilePresenter;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;

/**
 * Generic CRUD for repeatable profile sections (/app/profile/{section}).
 * Items are always scoped to the authenticated member: another member's item
 * ULID resolves to 404, never to a permission error that confirms it exists.
 */
class ProfileItemController
{
    public function __construct(
        private readonly ProfileItems $items,
        private readonly ProfileCompleteness $completeness,
        private readonly OrcidClient $orcid,
    ) {}

    public function index(Request $request, string $section): Response
    {
        $this->assertSection($section);
        $definition = ProfileSections::items()[$section];
        $model = $definition['model'];
        $profile = IndividualProfile::query()->where('user_id', $request->user()->id)->firstOrFail();

        return Inertia::render('App/Profile/Section', [
            'section' => [
                'key' => $section,
                'title' => ProfileSections::SECTIONS[$section],
                'itemLabel' => $definition['label'],
                'help' => $definition['help'] ?? null,
                'fields' => $definition['fields'],
                'visibility' => $profile->visibilityFor($section)->value,
                'verifiable' => in_array($section, ProfilePresenter::VERIFIABLE_SECTIONS, true),
            ],
            'items' => $model::query()->where('user_id', $request->user()->id)->orderBy('sort_order')->orderByDesc('id')->get()
                ->map(fn (ProfileItem $item) => $this->items->toForm($item, $section)),
            'countries' => Countries::getNames(),
            'orcid' => $section === 'links' ? [
                'available' => $this->orcid->isEnabled(),
                'connected' => ProfileLink::query()->where('user_id', $request->user()->id)->where('type', 'orcid')->where('status', 'verified')->value('value'),
            ] : null,
        ]);
    }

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
        $this->items->fill($item, $section, $data)->save();
        $this->refresh($request);

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, string $section, string $ulid): RedirectResponse
    {
        $this->ownItem($request, $section, $ulid)->delete();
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
