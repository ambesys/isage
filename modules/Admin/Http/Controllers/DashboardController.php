<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Admin\Services\LaunchReadiness;
use Modules\Admin\Services\ServerHealth;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Moderation\Models\ModerationCase;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Models\SupportTicket;
use Modules\Publications\Models\PublicationReport;

/**
 * Admin dashboard. Every figure is a live database count (PRD 11.2).
 */
class DashboardController
{
    public function __invoke(Request $request, ServerHealth $health, LaunchReadiness $launch): Response
    {
        $byGroup = DB::table('user_academic_roles')
            ->join('academic_roles', 'academic_roles.id', '=', 'user_academic_roles.academic_role_id')
            ->where('user_academic_roles.is_primary', true)
            ->select('academic_roles.role_group', DB::raw('count(*) as total'))
            ->groupBy('academic_roles.role_group')
            ->pluck('total', 'role_group');

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'members_total' => User::query()->count(),
                'members_active' => User::query()->where('status', 'active')->whereNotNull('email_verified_at')->count(),
                'members_unverified' => User::query()->whereNull('email_verified_at')->count(),
                'members_suspended' => User::query()->where('status', 'suspended')->count(),
                'registrations_7d' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'organizations_active' => Organization::query()->claimed()->where('status', 'active')->count(),
                'claims_pending' => OrganizationClaim::query()->where('status', 'submitted')->count(),
                'name_changes' => NameChange::query()->where('status', 'pending')->count(),
                'publication_reports' => PublicationReport::query()->where('status', 'open')->count(),
                'collaborations_pending' => CollaborationRequest::query()->where('status', 'pending')->count(),
                'moderation_open' => ModerationCase::query()->where('status', 'open')->orWhereHas('appeal', fn ($q) => $q->where('status', 'open'))->count(),
                'support_open' => SupportTicket::query()->where('status', 'open')->count(),
            ],
            'server' => $request->user()?->can('system.health') ? $health->checks() : null,
            // Until the site is open to search engines, it is not launched.
            'launch' => $request->user()?->can('settings.general') && ! settings('seo.allow_indexing')
                ? ['checks' => $launch->checks(), 'owner' => LaunchReadiness::OWNER_CONFIRMS, 'switches' => $launch->switches()] : null,
            'byRoleGroup' => $byGroup,
            'recentAudit' => AuditLog::query()->latest('id')->limit(10)->get(['action', 'actor_type', 'created_at'])
                ->map(fn (AuditLog $a) => ['action' => $a->action, 'actor' => $a->actor_type, 'at' => $a->created_at->diffForHumans()]),
        ]);
    }
}
