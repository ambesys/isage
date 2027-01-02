<?php

namespace Modules\Leads\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Notifications\LeadInvitation;
use Modules\Platform\Services\Settings;
use Throwable;

/**
 * Sends invitations slowly. Staff put people in the queue; the scheduled command
 * sends a few at a time and checks everything again just before each message.
 */
class Invitations
{
    /** Nobody gets more than this many invitations, ever. */
    public const MAX_PER_PERSON = 3;

    public const DAYS_BETWEEN = 14;

    /** The scheduled command runs every 5 minutes. */
    private const RUNS_PER_HOUR = 12;

    private const STOP_AFTER_FAILURES = 3;

    public function __construct(private readonly Settings $settings, private readonly Suppressions $suppressions) {}

    /** @return list<string> what is still missing before anything can be sent */
    public function missing(): array
    {
        return array_values(array_filter([
            $this->settings->isMissingKeys('invitations.enabled') ? 'A sending service for invitations, set up on the server.' : null,
            $this->settings->get('invitations.enabled') ? null : 'The switch "Send invitations to leads" in the settings.',
            filled($this->settings->get('invitations.postal_address')) ? null : 'A postal address for the invitation, in the settings.',
            $this->settings->get('registration.open') ? null : 'Sign-ups are closed, so nobody could accept.',
        ]));
    }

    /** @return Builder<Lead> people who may get an invitation now */
    public function eligible(): Builder
    {
        return Lead::query()->where('status', 'new')->whereNull('user_id')
            ->whereHas('import', fn (Builder $q) => $q->whereIn('basis', array_keys(LeadImport::BASES)))
            ->where('invites_sent', '<', self::MAX_PER_PERSON)
            ->where(fn (Builder $q) => $q->whereNull('domain_check')->orWhere('domain_check', 'ok'))
            ->where(fn (Builder $q) => $q->whereNull('last_invited_at')->orWhere('last_invited_at', '<=', now()->subDays(self::DAYS_BETWEEN)))
            // Any account counts, also one whose address is not confirmed yet.
            ->whereNotExists(fn ($q) => $q->from('users')->whereColumn('users.email', 'leads.email'));
    }

    /** @return Builder<Lead> people who may get an invitation, never had one and are not waiting for one */
    public function neverInvited(): Builder
    {
        return $this->eligible()->where('invites_sent', 0)->whereNull('invite_queued_at');
    }

    /**
     * @param  list<string>  $ulids
     * @return int how many were added to the queue
     */
    public function queue(array $ulids): int
    {
        $ids = $this->eligible()->whereIn('ulid', $ulids)->whereNull('invite_queued_at')->pluck('id');

        return Lead::query()->whereKey($ids)->toBase()->update(['invite_queued_at' => now(), 'invite_failed_at' => null]);
    }

    public function cancel(): int
    {
        return Lead::query()->whereNotNull('invite_queued_at')->toBase()->update(['invite_queued_at' => null]);
    }

    /**
     * @param  int|null  $limit  most messages in this run, instead of an even share of the hour
     * @return array{sent: int, failed: int}
     */
    public function sendDue(?int $limit = null): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        if ($this->missing() !== []) {
            return $result;
        }

        $perHour = (int) $this->settings->get('invitations.per_hour');
        $sentSince = fn (Carbon $time): int => Lead::query()->where('last_invited_at', '>', $time)->count();
        $limit = min(
            $limit ?? (int) ceil($perHour / self::RUNS_PER_HOUR),
            $perHour - $sentSince(now()->subHour()),
            (int) $this->settings->get('invitations.per_day') - $sentSince(now()->subDay()),
        );
        if ($limit < 1) {
            return $result;
        }

        // Someone who joined or was invited since then must not stay in the queue.
        $queued = Lead::query()->whereNotNull('invite_queued_at')->pluck('id');
        foreach ($queued->chunk(500) as $ids) {
            Lead::query()->whereKey($ids->diff($this->eligible()->whereKey($ids)->pluck('id')))->toBase()->update(['invite_queued_at' => null]);
        }

        $inARow = 0;
        $due = $this->eligible()->whereNotNull('invite_queued_at')->where('domain_check', 'ok')->orderBy('invite_queued_at')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($due as $id) {
            $before = $this->claim($id);
            if ($before === null) {
                continue;
            }
            $lead = Lead::query()->with('import')->findOrFail($id);
            try {
                Notification::route('mail', $lead->email)->notifyNow(new LeadInvitation($lead));
                $result['sent']++;
                $inARow = 0;
            } catch (Throwable $e) {
                // The reason can contain the address, so only its kind is logged.
                Log::warning('An invitation could not be sent.', ['lead' => $lead->ulid, 'error' => $e::class, 'code' => $e->getCode()]);
                $lead->newQuery()->whereKey($id)->toBase()->update($before + ['invite_failed_at' => now()]);
                $result['failed']++;
                if (++$inARow >= self::STOP_AFTER_FAILURES) {
                    break; // the service itself is probably down
                }
            }
        }

        return $result;
    }

    /**
     * Counts the invitation before it is sent: after a crash, somebody may get
     * no message, but never the same one twice.
     *
     * @return array{invites_sent: int, last_invited_at: mixed}|null values to put back when sending fails
     */
    private function claim(int $id): ?array
    {
        return DB::transaction(function () use ($id) {
            $lead = $this->eligible()->whereNotNull('invite_queued_at')->whereKey($id)->lockForUpdate()->first();
            if ($lead === null) {
                return null;
            }
            if ($this->suppressions->among([$lead->email]) !== []) {
                $lead->delete();

                return null;
            }
            $before = ['invites_sent' => $lead->invites_sent, 'last_invited_at' => $lead->last_invited_at];
            $lead->forceFill(['invites_sent' => $lead->invites_sent + 1, 'last_invited_at' => now(), 'invite_queued_at' => null, 'invite_failed_at' => null])->save();

            return $before;
        });
    }
}
