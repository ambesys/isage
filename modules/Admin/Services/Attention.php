<?php

namespace Modules\Admin\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Membership\Models\SupporterPayment;
use Modules\Moderation\Models\ModerationAppeal;
use Modules\Moderation\Models\ModerationCase;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Platform\Models\SupportTicket;
use Modules\Publications\Models\PublicationReport;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationRequest;

/**
 * What waits for a decision by staff, for the dashboard. Counts what the queue pages list,
 * and only the queues this staff member may open.
 */
class Attention
{
    public function __construct(private readonly ServerHealth $health) {}

    /** @return list<array{key: string, label: string, url: string, count: ?int, since: ?string, late: int, urgent: int, note: ?string}>|null null without a queue to watch */
    public function for(User $staff): ?array
    {
        $queues = array_filter($this->queues($staff), fn (array $q) => $staff->can($q['can']));
        $server = $staff->can('system.health');
        if ($queues === [] && ! $server) {
            return null;
        }

        $items = [];
        foreach ($queues as $key => $queue) {
            $count = (clone $queue['query'])->count();
            if ($count === 0) {
                continue;
            }
            $oldest = Carbon::parse((clone $queue['query'])->min($queue['since']));
            $late = (clone $queue['query'])->where($queue['late'] ?? fn (Builder $q) => $q->where($queue['since'], '<', $this->ago('other_days')))->count();
            $items[] = [
                'key' => $key, 'label' => $queue['label'], 'url' => $queue['url'], 'count' => $count,
                'since' => $oldest->diffForHumans(), 'late' => $late,
                'urgent' => isset($queue['urgent']) ? (clone $queue['query'])->where($queue['urgent'], true)->count() : 0,
                'note' => null, 'at' => $oldest->getTimestamp(),
            ];
        }

        usort($items, fn (array $a, array $b) => [$b['urgent'] > 0, $b['late'] > 0, $a['at']] <=> [$a['urgent'] > 0, $a['late'] > 0, $b['at']]);
        $items = array_map(fn (array $i) => array_diff_key($i, ['at' => 0]), $items);

        // A server problem can stop everything else, so it comes first.
        $problems = $server ? array_filter($this->health->checks(), fn (array $c) => ! $c['ok']) : [];

        return [
            ...array_map(fn (array $c) => [
                'key' => $c['key'], 'label' => "{$c['label']}: {$c['value']}", 'url' => '#server-title', 'count' => null,
                'since' => null, 'late' => 0, 'urgent' => 1, 'note' => $c['advice'],
            ], array_values($problems)),
            ...$items,
        ];
    }

    /** @return array<string, int> */
    public function limits(): array
    {
        return array_map('intval', settings()->group('attention'));
    }

    private function ago(string $limit): Carbon
    {
        $value = (int) settings("attention.{$limit}");

        return str_ends_with($limit, '_hours') ? now()->subHours($value) : now()->subDays($value);
    }

    /** @return array<string, array{label: string, can: string, url: string, query: Builder<covariant \Illuminate\Database\Eloquent\Model>, since: string, late?: Closure, urgent?: string}> */
    private function queues(User $staff): array
    {
        return [
            'reports' => ['label' => 'Reported members', 'can' => 'moderation.view_reports', 'url' => '/admin/moderation', 'since' => 'created_at', 'urgent' => 'is_urgent',
                'late' => fn (Builder $q) => $q->where('created_at', '<', $this->ago('report_days'))
                    ->orWhere(fn (Builder $u) => $u->where('is_urgent', true)->where('created_at', '<', $this->ago('urgent_report_hours'))),
                'query' => ModerationCase::query()->for($staff)->where('status', 'open')],
            'appeals' => ['label' => 'Appeals', 'can' => 'moderation.view_reports', 'url' => '/admin/moderation?show=appeals', 'since' => 'created_at',
                'late' => fn (Builder $q) => $q->where('created_at', '<', $this->ago('appeal_days')),
                'query' => ModerationAppeal::query()->where('status', 'open')->whereIn('case_id', ModerationCase::query()->for($staff)->select('id'))],
            // Requests that wait for the member's answer are not waiting for us.
            'verification' => ['label' => 'Verification requests', 'can' => 'verification.view_queue', 'url' => '/admin/verification', 'since' => 'submitted_at',
                'late' => fn (Builder $q) => $q->where('sla_due_at', '<', now()),
                'query' => VerificationRequest::query()->whereIn('status', [RequestStatus::Submitted, RequestStatus::UnderReview])
                    ->when(! $staff->can('verification.decide_individual') && ! $staff->can('verification.view_queue_all'), fn ($q) => $q->where('kind', 'organization'))],
            'name_changes' => ['label' => 'Name changes', 'can' => 'verification.decide_individual', 'url' => '/admin/name-changes', 'since' => 'created_at',
                'query' => NameChange::query()->where('status', 'pending')],
            'messages' => ['label' => 'Contact messages', 'can' => 'support.tickets', 'url' => '/admin/messages', 'since' => 'created_at',
                'query' => SupportTicket::query()->where('status', 'open')],
            'collaborations' => ['label' => 'Collaboration requests to check', 'can' => 'moderation.view_reports', 'url' => '/admin/collaborations', 'since' => 'updated_at',
                'query' => CollaborationRequest::query()->where('user_id', '!=', $staff->id)->where('status', 'pending')],
            'publications' => ['label' => 'Publication reports', 'can' => 'publications.resolve_corrections', 'url' => '/admin/publications', 'since' => 'created_at',
                'query' => PublicationReport::query()->where('status', 'open')],
            'email_domains' => ['label' => 'E-mail domains to approve', 'can' => 'organizations.manage', 'url' => '/admin/organizations/email-domains', 'since' => 'created_at',
                'query' => AffiliationDomain::query()->where('status', 'pending')->whereHas('organization')],
            'identifiers' => ['label' => 'Organization identifiers to check', 'can' => 'organizations.manage', 'url' => '/admin/organizations/identifiers', 'since' => 'created_at',
                'query' => LinkedIdentifier::query()->forReview()->whereIn('organization_id', Organization::query()->reviewed()->select('id'))],
            'supporters' => ['label' => 'Supporter payments to check', 'can' => 'memberships.manage_lifecycle', 'url' => '/admin/supporters', 'since' => 'created_at',
                'query' => SupporterPayment::query()->where('status', 'reported')->whereHas('supporter', fn (Builder $q) => $q->where('user_id', '!=', $staff->id))],
            'partner_offers' => ['label' => 'Partner offers to check', 'can' => 'organizations.manage', 'url' => '/admin/organizations/partners', 'since' => 'created_at',
                'query' => PartnerOffer::query()->waiting()],
            'ror_updates' => ['label' => 'ROR updates to decide', 'can' => 'organizations.manage', 'url' => '/admin/organizations/ror-updates', 'since' => 'created_at',
                'query' => RorUpdateProposal::query()->pending()->forStaff()->whereHas('organization')],
        ];
    }
}
