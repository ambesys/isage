<?php

namespace Modules\Profiles\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Identity\Actions\NameChanges;
use Modules\Identity\Support\PrintableName;

/** The name is locked after sign-up. A change is a request that staff approve. */
class NameChangeController
{
    public function store(Request $request, NameChanges $names): RedirectResponse
    {
        $names->request($request->user(), $request->validate([
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'name_latin' => ['nullable', 'string', 'max:200', function (string $attribute, mixed $value, Closure $fail) {
                if (! PrintableName::latin(trim((string) $value))) {
                    $fail('Please use Latin letters (A–Z, including accented letters).');
                }
            }],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], ['reason.required' => 'Tell us why, so that we can check it.', 'reason.min' => 'Please explain in a few more words.']));

        return back()->with('success', 'We received your request. Your name stays as it is until our staff have checked it.');
    }

    public function destroy(Request $request, NameChanges $names): RedirectResponse
    {
        $names->withdraw($request->user());

        return back()->with('success', 'Request withdrawn.');
    }
}
