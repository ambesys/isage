<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Identity\Exceptions\LastWayToSignIn;
use Modules\Profiles\Services\ProfileEntries;
use Modules\Profiles\Support\ProfileSections;

/**
 * Adds, changes and removes entries of repeatable profile sections (/app/profile/{section}).
 * The pages with their forms are the tabs of ProfileController.
 * Items are always scoped to the authenticated member: another member's item
 * ULID resolves to 404, never to a permission error that confirms it exists.
 */
class ProfileItemController
{
    public function __construct(private readonly ProfileEntries $entries) {}

    public function store(Request $request, string $section): RedirectResponse
    {
        $this->entries->add($request->user(), $section, $request->all());

        return back()->with('success', ProfileSections::items()[$section]['label'].' added.');
    }

    public function update(Request $request, string $section, string $ulid): RedirectResponse
    {
        try {
            $this->entries->change($request->user(), $section, $ulid, $request->all());
        } catch (LastWayToSignIn $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, string $section, string $ulid): RedirectResponse
    {
        try {
            $this->entries->remove($request->user(), $section, $ulid);
        } catch (LastWayToSignIn $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Removed.');
    }
}
