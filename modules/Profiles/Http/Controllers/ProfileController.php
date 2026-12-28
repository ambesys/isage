<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PrintableName;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Integrations\Subjects\SubjectDirectory;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\ImageUploader;
use Modules\Platform\Services\Slugs;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Profiles\Events\ProfileChanged;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Models\ProfileSectionVisibility;
use Modules\Profiles\Models\ResearchInterest;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Services\ProfilePresenter;
use Modules\Profiles\Services\ProfileSubjects;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ProfileSections;
use Modules\Profiles\Support\ViewerContext;
use Modules\Shared\Enums\Visibility;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Languages;

/**
 * Member's own profile editor (/app/profile/…, one address for each tab). The tabs Publications
 * and Verification belong to their own modules. Every action works on the
 * authenticated member's own profile only — there is no profile id in the URL.
 */
class ProfileController
{
    public function __construct(private readonly ProfileCompleteness $completeness, private readonly ProfileEditor $editor) {}

    private function profile(Request $request): IndividualProfile
    {
        return IndividualProfile::query()->with(['photo', 'sectionVisibility'])->where('user_id', $request->user()->id)->firstOrFail();
    }

    public function basics(Request $request): Response
    {
        $profile = $this->profile($request);
        $user = $request->user()->load('academicRoles');

        return Inertia::render('App/Profile/Basics', [
            'profile' => [
                ...$profile->only(['username', 'given_name', 'family_name', 'headline', 'bio', 'country_code', 'city', 'primary_language']),
                'photo_url' => $profile->photo?->url(),
            ],
            'name' => $this->name($user),
            'roles' => [
                'selected' => $user->academicRoles->pluck('code'),
                'primary' => $user->primaryRole()?->code,
                'groups' => AcademicRole::groupedOptions(),
            ],
            'subjects' => ProfileSubjects::for($user->id)->map(fn (SubjectArea $s) => $s->option()),
            'suggestedSubjects' => app(ProfilePublications::class)->subjects($user->id),
            'interests' => DB::table('profile_research_interests')
                ->join('research_interests', 'research_interests.id', '=', 'research_interest_id')
                ->where('user_id', $user->id)->orderBy('sort_order')->pluck('name'),
            'contact' => $this->editor->sections($profile, ['contact'])[0],
            'countries' => Countries::getNames(),
            'languages' => Languages::getNames(),
        ]);
    }

    public function affiliations(Request $request): Response
    {
        return Inertia::render('App/Profile/Affiliations', [
            'sections' => $this->editor->sections($this->profile($request), ProfileSections::TABS['affiliations']),
            'countries' => Countries::getNames(),
        ]);
    }

    public function linkedIds(Request $request, OrcidClient $orcid): Response
    {
        return Inertia::render('App/Profile/LinkedIds', [
            'section' => $this->editor->sections($this->profile($request), ['links'])[0],
            'orcid' => [
                'available' => $orcid->isEnabled(),
                'connected' => ProfileLink::query()->where('user_id', $request->user()->id)->where('type', 'orcid')->where('status', 'verified')->value('value'),
            ],
        ]);
    }

    public function visibility(Request $request): Response
    {
        $profile = $this->profile($request);

        return Inertia::render('App/Profile/Visibility', [
            'visibility' => $profile->visibility->value,
            'sections' => collect(ProfileSections::SECTIONS)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'visibility' => $profile->visibilityFor($key)->value,
                'edit_url' => ProfileSections::editUrl($key),
            ])->values(),
            'visibilityOptions' => Visibility::options(),
            'preferences' => $request->user()->preferences->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'open_to_expert_requests']),
        ]);
    }

    /** @return array<string, mixed> */
    private function name(User $user): array
    {
        $last = NameChange::query()->where('user_id', $user->id)->where('status', '!=', 'withdrawn')->latest('id')->first();

        return [
            'full' => $user->name,
            'latin' => $user->name_latin,
            'needs_latin' => $user->name_latin === null && ! PrintableName::check($user->name),
            'pending' => $last?->status === 'pending' ? ['name' => $last->fullName(), 'latin' => $last->name_latin, 'since' => $last->created_at->toFormattedDateString()] : null,
            'declined' => $last?->status === 'declined' ? ['name' => $last->fullName(), 'note' => $last->note] : null,
        ];
    }

    public function updateBasics(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:220'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'country_code' => ['nullable', Rule::in(Countries::getCountryCodes())],
            'city' => ['nullable', 'string', 'max:100'],
            'primary_language' => ['nullable', Rule::in(array_keys(Languages::getNames()))],
        ]);

        $profile = $this->profile($request);
        $profile->update($data);
        $this->completeness->refresh($profile);

        return back()->with('success', 'Profile saved.');
    }

    public function updateUsername(Request $request, Slugs $slugs, Audit $audit): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'username' => [
                'required', 'string', 'min:3', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::unique('individual_profiles', 'username')->ignore($profile->id),
                function ($attribute, $value, $fail) use ($slugs, $profile) {
                    if ($slugs->isReserved($value)) {
                        $fail('This username is reserved.');
                    }
                    $previousOwner = $slugs->resolveOld($profile->getMorphClass(), $value);
                    if ($previousOwner !== null && $previousOwner !== $profile->id) {
                        $fail('This username is not available.');
                    }
                },
            ],
        ], ['username.regex' => 'Use lowercase letters, numbers and hyphens only.']);

        if ($data['username'] === $profile->username) {
            return back();
        }

        $recentChanges = AuditLog::query()->where('action', 'profile.username_changed')
            ->where('auditable_type', $profile->getMorphClass())->where('auditable_id', $profile->id)
            ->where('created_at', '>=', now()->subYear())->count();
        if ($recentChanges >= 2) {
            return back()->withErrors(['username' => 'You can change your username twice per year.']);
        }

        DB::transaction(function () use ($profile, $data, $slugs, $audit) {
            $old = $profile->username;
            $slugs->remember($profile, $old);
            $profile->update(['username' => $data['username']]);
            $audit->record('profile.username_changed', $profile); // no names in the audit log
        });

        return back()->with('success', 'Username changed. Your old profile address now redirects to the new one.');
    }

    public function updateRoles(Request $request): RedirectResponse
    {
        $codes = AcademicRole::query()->active()->pluck('code')->all();
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1', 'max:10'],
            'roles.*' => ['string', 'distinct', Rule::in($codes)],
            'primary' => ['required', 'string', 'in_array:roles.*'],
        ]);

        $roles = AcademicRole::query()->whereIn('code', $data['roles'])->get();
        $request->user()->academicRoles()->sync($roles->mapWithKeys(fn (AcademicRole $r) => [$r->id => ['is_primary' => $r->code === $data['primary']]])->all());
        AcademicRolesChanged::dispatch($request->user()->fresh());

        return back()->with('success', 'Roles saved.');
    }

    public function updateSubjects(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subjects' => ['present', 'array', 'max:'.ProfileSubjects::MAX],
            'subjects.*' => ['string', 'max:191'],
        ], ['subjects.max' => 'Choose up to '.ProfileSubjects::MAX.' subjects.']);
        ProfileSubjects::save($request->user()->id, $data['subjects']);
        ProfileChanged::dispatch($request->user()->id);

        return back()->with('success', 'Subjects saved.');
    }

    public function searchSubjects(Request $request, SubjectDirectory $subjects): JsonResponse
    {
        $q = $request->query('q');

        return response()->json(is_string($q) ? $subjects->search(mb_substr($q, 0, 100))->map(fn (SubjectArea $s) => $s->option()) : []);
    }

    public function updateInterests(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'interests' => ['present', 'array', 'max:15'],
            'interests.*' => ['string', 'min:2', 'max:80'],
        ]);

        $user = $request->user();
        DB::transaction(function () use ($data, $user) {
            $sync = [];
            foreach (array_values(array_unique(array_map('trim', $data['interests']))) as $i => $name) {
                $sync[ResearchInterest::findOrCreateByName($name)->id] = ['sort_order' => $i];
            }
            DB::table('profile_research_interests')->where('user_id', $user->id)->delete();
            foreach ($sync as $interestId => $pivot) {
                DB::table('profile_research_interests')->insert(['user_id' => $user->id, 'research_interest_id' => $interestId] + $pivot);
            }
        });

        $this->completeness->refresh($this->profile($request));
        ProfileChanged::dispatch($user->id);

        return back()->with('success', 'Research interests saved.');
    }

    public function updateVisibility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'visibility' => ['sometimes', Rule::in(['public', 'members', 'private'])],
            'sections' => ['required', 'array'],
            'sections.*' => [Rule::enum(Visibility::class)],
        ]);

        $profile = $this->profile($request);
        $profile->update(Arr::only($data, 'visibility'));
        foreach ($data['sections'] as $section => $visibility) {
            abort_unless(ProfileSections::exists($section), 422);
            ProfileSectionVisibility::set($profile->id, $section, Visibility::from($visibility));
        }
        ProfileChanged::dispatch($profile->user_id);

        return back()->with('success', 'Visibility settings saved.');
    }

    public function uploadPhoto(Request $request, ImageUploader $uploader): RedirectResponse
    {
        $request->validate(['photo' => ImageUploader::rules()]);
        $profile = $this->profile($request);

        $old = $profile->photo;
        $media = $uploader->store($request->file('photo'), 'profiles/photos', $request->user()->id, 800, 'Photo of '.$profile->display_name);
        $profile->update(['photo_media_id' => $media->id]);
        $uploader->delete($old);
        $this->completeness->refresh($profile);

        return back()->with('success', 'Photo updated.');
    }

    public function deletePhoto(Request $request, ImageUploader $uploader): RedirectResponse
    {
        $profile = $this->profile($request);
        $old = $profile->photo;
        $profile->update(['photo_media_id' => null]);
        $uploader->delete($old);
        $this->completeness->refresh($profile);

        return back()->with('success', 'Photo removed.');
    }

    /** "Preview as" — renders the real public page with a simulated viewer. */
    public function preview(Request $request, ProfilePresenter $presenter): View
    {
        $as = in_array($request->query('as'), ['public', 'member', 'connection'], true) ? $request->query('as') : 'public';
        $profile = $this->profile($request);
        $viewer = ViewerContext::preview($as);

        return view('profiles::show', $presenter->present($profile, $viewer) + [
            'robots' => 'noindex,nofollow',
            'previewAs' => $as,
            'profileHidden' => ! app(ProfileVisibility::class)->canViewProfile($viewer, $profile),
        ]);
    }
}
