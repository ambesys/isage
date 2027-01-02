<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Admin\Services\Attention;
use Modules\Admin\Services\LaunchReadiness;
use Modules\Admin\Services\ServerHealth;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Models\AuditLog;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfilePhotos;

/**
 * Admin dashboard. Every figure is a live database count (PRD 11.2).
 */
class DashboardController
{
    public function __invoke(Request $request, ServerHealth $health, LaunchReadiness $launch, Attention $attention): Response
    {
        $byGroup = DB::table('user_academic_roles')
            ->join('academic_roles', 'academic_roles.id', '=', 'user_academic_roles.academic_role_id')
            ->where('user_academic_roles.is_primary', true)
            ->select('academic_roles.role_group', DB::raw('count(*) as total'))
            ->groupBy('academic_roles.role_group')
            ->pluck('total', 'role_group');

        /** @var User $staff */
        $staff = $request->user();

        return Inertia::render('Admin/Dashboard', [
            'attention' => $attention->for($staff),
            'limits' => $attention->limits(),
            'canSetLimits' => $staff->can('settings.general'),
            'stats' => [
                'members_total' => User::query()->where('status', '!=', 'anonymized')->count(), // those are deleted
                'members_active' => User::query()->where('status', 'active')->whereNotNull('email_verified_at')->count(),
                'members_unverified' => User::query()->whereNull('email_verified_at')->count(),
                'members_suspended' => User::query()->where('status', 'suspended')->count(),
                'registrations_7d' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'organizations_active' => Organization::query()->claimed()->where('status', 'active')->count(),
            ],
            'newMembers' => $staff->can('members.view') ? $this->newMembers() : null,
            'server' => $staff->can('system.health') ? $health->checks() : null,
            // Until the site is open to search engines, it is not launched.
            'launch' => $staff->can('settings.general') && ! settings('seo.allow_indexing')
                ? ['checks' => $launch->checks(), 'owner' => LaunchReadiness::OWNER_CONFIRMS, 'after' => LaunchReadiness::AFTER_LAUNCH, 'switches' => $launch->switches()] : null,
            'byRoleGroup' => $byGroup,
            'recentAudit' => AuditLog::query()->latest('id')->limit(10)->get(['action', 'actor_type', 'created_at'])
                ->map(fn (AuditLog $a) => ['action' => $a->action, 'actor' => $a->actor_type, 'at' => $a->created_at->diffForHumans()]),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function newMembers(): array
    {
        $users = User::query()->with('academicRoles')->where('status', '!=', 'anonymized')->latest('id')->limit(8)->get();
        $profiles = IndividualProfile::query()->whereIn('user_id', $users->modelKeys())->get()->keyBy('user_id');
        $photos = ProfilePhotos::urls($users->modelKeys());

        return $users->map(fn (User $u) => [
            'ulid' => $u->ulid,
            'name' => $profiles->get($u->id)->display_name ?? $u->name,
            'photo' => $photos[$u->id] ?? null,
            'country' => $profiles->get($u->id)?->countryName(),
            'role' => $u->primaryRole()?->name,
            'verified' => $u->hasVerifiedEmail(),
            'joined' => $u->created_at->diffForHumans(),
        ])->all();
    }
}
