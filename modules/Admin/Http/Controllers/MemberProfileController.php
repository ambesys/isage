<?php

namespace Modules\Admin\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\NameChanges;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Exceptions\LastWayToSignIn;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PersonTitle;
use Modules\Identity\Support\PrintableName;
use Modules\Integrations\Models\SubjectArea;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\ImageUploader;
use Modules\Profiles\Events\ProfileChanged;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\BasicsForm;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Services\ProfileEntries;
use Modules\Profiles\Services\ProfileInterests;
use Modules\Profiles\Services\ProfileSubjects;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Languages;

/**
 * Super Administrators correct a member's profile when the member asked for it
 * or agreed. Every change needs that confirmation and a reason. The member is
 * told each time, and the audit log keeps the part and the reason, never the text.
 */
class MemberProfileController
{
    public function __construct(private readonly Audit $audit, private readonly ProfileCompleteness $completeness, private readonly ProfileInterests $interests) {}

    public function edit(Request $request, User $user, ProfileEditor $editor): Response
    {
        $profile = $this->profile($request, $user);
        $user->load('academicRoles');

        return Inertia::render('Admin/Members/Profile', [
            'member' => ['ulid' => $user->ulid, 'name' => $user->name, 'name_latin' => $user->name_latin, 'profile_url' => route('profiles.show', $profile->username)],
            'profile' => [...$profile->only(['title', 'given_name', 'family_name', 'headline', 'bio', 'country_code', 'city', 'primary_language']), 'photo_url' => $profile->photo?->url()],
            'roles' => ['selected' => $user->academicRoles->pluck('code'), 'primary' => $user->primaryRole()?->code, 'groups' => AcademicRole::groupedOptions()],
            'subjects' => ProfileSubjects::for($user->id)->map(fn (SubjectArea $s) => $s->option()),
            'interests' => $this->interests->of($user->id),
            'sections' => $editor->sections($profile, array_keys(ProfileSections::items())),
            'titles' => PersonTitle::OPTIONS,
            'countries' => Countries::getNames(),
            'languages' => Languages::getNames(),
        ]);
    }

    public function basics(Request $request, User $user): RedirectResponse
    {
        return $this->save($request, $user, 'Headline, about and place', function (IndividualProfile $profile) use ($request): void {
            $profile->update($request->validate(BasicsForm::rules()));
        });
    }

    public function name(Request $request, User $user, NameChanges $names): RedirectResponse
    {
        $this->profile($request, $user);
        $reason = $this->reason($request);
        $names->byStaff($user, $request->user(), $request->validate([
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'name_latin' => ['nullable', 'string', 'max:200', function (string $attribute, mixed $value, Closure $fail) {
                if (! PrintableName::latin(trim((string) $value))) {
                    $fail('Please use Latin letters (A–Z, including accented letters).');
                }
            }],
        ]) + ['reason' => $reason]);

        return back()->with('success', 'Name changed. The member has been told.');
    }

    public function roles(Request $request, User $user): RedirectResponse
    {
        return $this->save($request, $user, 'Academic roles', function () use ($request, $user): void {
            $data = $request->validate([
                'roles' => ['required', 'array', 'min:1', 'max:10'],
                'roles.*' => ['string', 'distinct', Rule::in(AcademicRole::query()->active()->pluck('code')->all())],
                'primary' => ['required', 'string', 'in_array:roles.*'],
            ]);
            $roles = AcademicRole::query()->whereIn('code', $data['roles'])->get();
            $user->academicRoles()->sync($roles->mapWithKeys(fn (AcademicRole $r) => [$r->id => ['is_primary' => $r->code === $data['primary']]])->all());
            AcademicRolesChanged::dispatch($user->fresh());
        });
    }

    public function subjects(Request $request, User $user): RedirectResponse
    {
        return $this->save($request, $user, 'Subjects', function () use ($request, $user): void {
            $data = $request->validate(['subjects' => ['present', 'array', 'max:'.ProfileSubjects::MAX], 'subjects.*' => ['string', 'max:191']]);
            ProfileSubjects::save($user->id, $data['subjects']);
        });
    }

    public function interests(Request $request, User $user): RedirectResponse
    {
        return $this->save($request, $user, 'Research interests', function () use ($request, $user): void {
            $this->interests->save($user->id, $request->validate(ProfileInterests::rules())['interests']);
        });
    }

    public function removePhoto(Request $request, User $user, ImageUploader $uploader): RedirectResponse
    {
        return $this->save($request, $user, 'Photo', function (IndividualProfile $profile) use ($uploader): void {
            $old = $profile->photo;
            $profile->update(['photo_media_id' => null]);
            $uploader->delete($old);
        });
    }

    public function addEntry(Request $request, User $user, string $section, ProfileEntries $entries): RedirectResponse
    {
        return $this->save($request, $user, ProfileSections::SECTIONS[$section], fn () => $entries->add($user, $section, $request->all()));
    }

    public function changeEntry(Request $request, User $user, string $section, string $ulid, ProfileEntries $entries): RedirectResponse
    {
        return $this->save($request, $user, ProfileSections::SECTIONS[$section], fn () => $entries->change($user, $section, $ulid, $request->all(), $request->user()));
    }

    public function removeEntry(Request $request, User $user, string $section, string $ulid, ProfileEntries $entries): RedirectResponse
    {
        return $this->save($request, $user, ProfileSections::SECTIONS[$section], fn () => $entries->remove($user, $section, $ulid, $request->user()));
    }

    /** @param Closure(IndividualProfile): void $change */
    private function save(Request $request, User $user, string $part, Closure $change): RedirectResponse
    {
        $profile = $this->profile($request, $user);
        $reason = $this->reason($request);
        try {
            $change($profile);
        } catch (LastWayToSignIn $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->completeness->refresh($profile->refresh());
        ProfileChanged::dispatch($user->id);
        $this->audit->record('profile.corrected_by_staff', $user, ['part' => $part, 'reason' => $reason], $request->user()->id, 'admin');
        $user->notify(new PlatformNotice('account_status', 'Our staff changed your profile', [
            'Part of your profile: '.$part.'.',
            'Reason: '.$reason,
            'Is something wrong? You can change it at any time, or contact us.',
        ], 'Open your profile', url('/app/profile/basics')));

        return back()->with('success', $part.' saved. The member has been told.');
    }

    private function reason(Request $request): string
    {
        return $request->validate([
            'staff_reason' => ['required', 'string', 'min:5', 'max:500'],
            'staff_agreed' => ['accepted'],
        ], [
            'staff_reason.required' => 'Write why you make this change. The member sees it.',
            'staff_reason.min' => 'Please explain in a few more words. The member sees it.',
            'staff_agreed.accepted' => 'Change a profile only when the member asked for it or agreed.',
        ])['staff_reason'];
    }

    private function profile(Request $request, User $user): IndividualProfile
    {
        abort_if($user->is($request->user()), 403, 'Change your own profile under Edit profile.');
        if ($user->status === AccountStatus::Anonymized) {
            throw ValidationException::withMessages(['staff_reason' => 'This account was deleted.']);
        }

        return IndividualProfile::query()->with(['photo', 'sectionVisibility'])->where('user_id', $user->id)->firstOrFail();
    }
}
