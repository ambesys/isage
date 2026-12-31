<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Admin\Services\MembershipDetails;
use Modules\Admin\Services\MemberSorting;
use Modules\Admin\Services\MemberVerifications;
use Modules\Identity\Database\Seeders\StaffRolesSeeder;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Moderation\Actions\DecideCases;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfilePhotos;
use Modules\Shared\Support\PublicId;
use Symfony\Component\Intl\Countries;

class MembersController
{
    public function index(Request $request, MemberSorting $sorting): Response
    {
        $canSeeEmail = $request->user()->can('members.view_private_fields');
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $membershipStatus = $request->query('membership');
        $hasMembershipFilter = is_string($membershipStatus) && MembershipStatus::tryFrom($membershipStatus) !== null;

        $sort = $sorting->chosen($request->query('sort'), $request->query('dir'), $canSeeEmail);
        $country = $request->query('country');

        $members = User::query()->with('academicRoles')
            ->leftJoin('individual_profiles', 'individual_profiles.user_id', '=', 'users.id')
            ->select('users.*', 'individual_profiles.username', 'individual_profiles.display_name', 'individual_profiles.country_code', 'individual_profiles.completeness_score')
            ->when($q !== '', function ($query) use ($q, $canSeeEmail) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(function ($w) use ($like, $canSeeEmail, $q) {
                    $w->where('users.name', 'like', $like)->orWhere('individual_profiles.username', 'like', $like);
                    $id = PublicId::normalise($q);
                    if (strlen($id) >= 4) { // short terms are names
                        $w->orWhereIn('users.id', Membership::query()->select('user_id')->whereNotNull('user_id')->where(fn ($m) => $m
                            ->where('public_id', 'like', "%{$id}%")
                            ->orWhereHas('certificates', fn ($c) => $c->where('public_id', $id))));
                    }
                    if ($canSeeEmail) {
                        $w->orWhere('users.email', mb_strtolower($q));
                    }
                });
            })
            ->when(in_array($status, array_column(AccountStatus::cases(), 'value'), true), fn ($query) => $query->where('users.status', $status))
            ->when($hasMembershipFilter, fn ($query) => $query->whereIn('users.id', Membership::query()->select('user_id')->whereNotNull('user_id')->where('status', $membershipStatus)))
            ->when(is_string($country) && $country !== '', fn ($query) => $query->where('individual_profiles.country_code', $country))
            ->tap(fn ($query) => $sorting->apply($query, $sort))
            ->paginate(25)
            ->withQueryString();
        $photos = ProfilePhotos::urls($members->pluck('id')->all());
        $memberships = Membership::query()->with('type')->whereIn('user_id', $members->pluck('id'))->get()->keyBy('user_id');

        return Inertia::render('Admin/Members/Index', [
            'members' => $members->through(fn (User $u) => [
                'ulid' => $u->ulid,
                'photo' => $photos[$u->id] ?? null,
                'name' => $u->getAttribute('display_name') ?? $u->name,
                'username' => $u->getAttribute('username'),
                'email' => $canSeeEmail ? $u->getAttributes()['email'] : null,
                'status' => $u->status->value,
                'membership' => ($m = $memberships->get($u->id)) ? ['public_id' => $m->displayId(), 'category' => $m->type->code, 'status' => $m->status->value] : null,
                'verified' => $u->email_verified_at !== null,
                'country' => ($code = $u->getAttribute('country_code')) && Countries::exists($code) ? Countries::getName($code) : null,
                'role' => $u->primaryRole()?->name,
                'profile' => $u->getAttribute('completeness_score'),
                'last_login' => $u->last_login_at?->toDateString(),
                'joined' => $u->created_at->toDateString(),
                'is_self' => $u->is($request->user()),
            ]),
            'filters' => ['q' => $q, 'status' => $status, 'membership' => $membershipStatus, 'country' => $country],
            'sort' => $sort,
            'countries' => $sorting->countries(),
            'membershipStatuses' => array_column(MembershipStatus::cases(), 'value'),
            'statuses' => array_column(AccountStatus::cases(), 'value'),
            'actions' => BulkMembersController::actionsFor($request->user()),
            'deletionDays' => (int) settings('privacy.deletion_cooling_off_days'),
        ]);
    }

    public function show(Request $request, User $user, MemberVerifications $verifications, MembershipDetails $details): Response
    {
        $user->load('academicRoles', 'roles');
        $profile = IndividualProfile::query()->where('user_id', $user->id)->first();
        $membership = Membership::query()->where('user_id', $user->id)->first();
        $actor = $request->user();

        return Inertia::render('Admin/Members/Show', [
            'member' => [
                'ulid' => $user->ulid,
                'name' => $user->name,
                'email' => $actor->can('members.view_private_fields') ? $user->getAttributes()['email'] : null,
                'status' => $user->status->value,
                'verified_at' => $user->email_verified_at?->toDateTimeString(),
                'joined' => $user->created_at->toDateTimeString(),
                'last_login' => $user->last_login_at?->toDateTimeString(),
                'two_factor' => $user->hasConfirmedTwoFactor(),
                'academic_roles' => $user->academicRoles->pluck('name'),
                'staff_roles' => $user->roles->pluck('name'),
                'username' => $profile?->username,
                'photo' => $profile?->photo?->url(),
                'membership' => $membership ? ['ulid' => $membership->ulid, 'public_id' => $membership->displayId(), 'status' => $membership->status->value] : null,
                'profile_url' => $profile ? route('profiles.show', $profile->username) : null,
                'is_self' => $user->is($actor),
            ],
            'membership' => $membership ? $details->of($membership, $actor) : null,
            'verifications' => $actor->can('verification.view_queue') ? $verifications->of($user, $actor) : null,
            'staffRoleOptions' => collect(StaffRolesSeeder::ROLES)->map(fn ($r, $key) => ['value' => $key, 'label' => $r['label']])->values(),
            'actions' => array_values(array_intersect(BulkMembersController::actionsFor($actor), array_filter([
                $user->hasVerifiedEmail() || ! $user->isActive() ? null : 'remind',
                $user->status === AccountStatus::PendingDeletion ? 'keep' : null,
            ]))),
            'can' => [
                'edit' => $profile !== null && $actor->can('members.edit_profile') && ! $user->is($actor) && $user->status !== AccountStatus::Anonymized,
                'passwordLink' => $actor->can('members.view_private_fields') && $user->isActive() && ! $user->is($actor),
                'suspend' => $actor->can('members.suspend') && ! $user->is($actor),
                'manageStaff' => $actor->can('staff.manage') && ! $user->is($actor),
            ],
            'audit' => AuditLog::query()
                ->where(fn ($w) => $w->where('auditable_type', $user->getMorphClass())->where('auditable_id', $user->id))
                ->orWhere('actor_user_id', $user->id)
                ->latest('id')->limit(20)->get()
                ->map(fn (AuditLog $a) => ['action' => $a->action, 'changes' => $a->changes, 'at' => $a->created_at->toDateTimeString()]),
        ]);
    }

    /** The link goes to the member's own address. Staff never see it. */
    public function sendPasswordLink(Request $request, User $user, Audit $audit): RedirectResponse
    {
        abort_unless($user->isActive() && ! $user->is($request->user()), 422, 'This is not possible for this account.');
        $sent = Password::broker()->sendResetLink(['email' => $user->email]);
        if ($sent !== Password::RESET_LINK_SENT) {
            return back()->with('error', 'Not sent. A link was already sent a moment ago. Wait a minute and try again.');
        }
        $audit->record('user.password_link_sent', $user, [], $request->user()->id, 'admin');

        return back()->with('success', 'The member gets an e-mail with a link to choose a new password.');
    }

    public function updateStatus(Request $request, User $user, DecideCases $cases): RedirectResponse
    {
        Gate::authorize('members.suspend');
        $data = $request->validate([
            'status' => ['required', Rule::in([AccountStatus::Active->value, AccountStatus::Suspended->value])],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        match (AccountStatus::from($data['status'])) {
            $user->status => null,
            AccountStatus::Suspended => $cases->suspend($user, $request->user(), $data['reason']),
            default => $cases->restore($user, $request->user(), $data['reason']),
        };

        return back()->with('success', $data['status'] === 'suspended' ? 'Account suspended.' : 'Account restored.');
    }

    public function updateStaffRoles(Request $request, User $user, Audit $audit): RedirectResponse
    {
        Gate::authorize('staff.manage');
        abort_if($user->is($request->user()), 422, 'You cannot change your own staff roles.');

        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => [Rule::in(array_keys(StaffRolesSeeder::ROLES))],
        ]);

        abort_unless($user->hasVerifiedEmail(), 422, 'Only verified members can become staff.');

        $before = $user->getRoleNames()->all();
        $user->syncRoles($data['roles']);
        $audit->record('staff.roles_changed', $user, ['from' => $before, 'to' => $data['roles']], $request->user()->id, 'admin');

        return back()->with('success', 'Staff roles updated. New staff must enable two-factor authentication before using the admin area.');
    }
}
