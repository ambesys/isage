<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\BasicsForm;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSetup;

/** /app/profile/setup/{step}: Edit profile in small steps. It only shows forms; they save where the tabs save. */
class ProfileSetupController
{
    public function __invoke(Request $request, BasicsForm $basics, ProfileEditor $editor, ProfileCompleteness $completeness, string $step = 'about'): Response
    {
        $profile = IndividualProfile::query()->with(['photo', 'sectionVisibility'])->where('user_id', $request->user()->id)->firstOrFail();
        $done = array_column($completeness->checklist($profile), 'done', 'key');

        return Inertia::render('App/Profile/Setup', [
            'step' => $step,
            'hint' => ProfileSetup::STEPS[$step]['hint'],
            'steps' => collect(ProfileSetup::STEPS)->map(fn (array $s, string $key) => [
                'key' => $key, 'label' => $s['label'], 'href' => '/app/profile/setup/'.$key,
                'done' => $s['needs'] !== [] && ! in_array(false, array_map(fn (string $need) => $done[$need], $s['needs']), true),
            ])->values(),
            'sections' => $editor->sections($profile, ProfileSetup::STEPS[$step]['sections']),
            'basics' => $basics->props($request, $profile),
        ]);
    }
}
