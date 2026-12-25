<?php

namespace Modules\Organizations\Ror;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Integrations\Contracts\FollowsRor;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Platform\Services\Audit;

/**
 * Brings organizations linked to ROR in line with the local copy
 * (docs/INTEGRATION_SPECIFICATION.md §3). Unclaimed pages update by
 * themselves. On a claimed page nothing changes until a representative agrees.
 */
class FollowRorChanges implements FollowsRor
{
    private const NOTHING = ['organizations_updated' => 0, 'prompts_sent' => 0, 'references_moved' => 0, 'for_review' => 0];

    /** @var array<string, int> */
    private array $done = self::NOTHING;

    public function __construct(private readonly RorDirectory $directory, private readonly Audit $audit) {}

    public function follow(): array
    {
        $this->done = self::NOTHING;

        LinkedIdentifier::query()->where('type', 'ror')->whereNotNull('exclusive_key')->whereNotNull('organization_id')
            ->lazyById(200)
            ->each(function (LinkedIdentifier $identifier): void {
                $organization = Organization::query()->find($identifier->organization_id);
                if (! $organization) {
                    return;
                }

                $record = $this->directory->find($identifier->value);
                $record?->status === 'active'
                    ? $this->bringUpToDate($organization, $record)
                    : $this->retire($organization, $identifier);
            });

        return $this->done;
    }

    /** Applies or offers what is new in ROR since the last time. */
    public function bringUpToDate(Organization $organization, RorRecord $record): void
    {
        $new = RorFields::of($record);
        $seen = $organization->ror_values ?? [];
        $fresh = array_filter($new, fn ($value, $field) => ! array_key_exists($field, $seen) || $seen[$field] !== $value, ARRAY_FILTER_USE_BOTH);
        if ($fresh === []) {
            return;
        }

        $claimed = $organization->isClaimed();
        $notice = DB::transaction(function () use ($organization, $new, $seen, $fresh, $claimed): bool {
            $current = RorFields::current($organization);
            $apply = [];
            $ask = [];

            foreach ($fresh as $field => $value) {
                if ($value === $current[$field] || ($field === 'country_code' && $value === null)) {
                    continue;
                }
                // On an unclaimed page, a value that differs from what ROR gave us was edited by staff.
                if (! $claimed && ($seen[$field] ?? null) === $current[$field]) {
                    $apply[$field] = $value;
                } elseif ($value !== null) {
                    $ask[$field] = ['from' => $current[$field], 'to' => $value];
                }
            }

            $organization->update($apply + ['ror_values' => $new]);
            if ($apply !== []) {
                $this->audit->record('organization.ror_updated', $organization, ['fields' => array_keys($apply)]);
                $this->done['organizations_updated']++;
            }

            return $ask !== [] && $this->ask($organization, $ask, $new, $claimed);
        });

        if ($notice) {
            $this->notifyRepresentatives($organization, 'ROR update available for '.$organization->official_name, 'ROR has new details for this organization. Nothing changes until you accept them.');
        }
    }

    /**
     * @param  array<string, array{from: string|null, to: string}>  $ask
     * @param  array<string, string|null>  $new
     */
    private function ask(Organization $organization, array $ask, array $new, bool $claimed): bool
    {
        // One open question at a time: carry over what was not answered yet.
        $open = RorUpdateProposal::query()->pending()->where('organization_id', $organization->id)->where('kind', 'fields')->get();
        $current = RorFields::current($organization);
        foreach ($open as $proposal) {
            foreach (array_keys($proposal->changes) as $field) {
                if (! isset($ask[$field]) && $new[$field] !== null && $new[$field] !== $current[$field]) {
                    $ask[$field] = ['from' => $current[$field], 'to' => $new[$field]];
                }
            }
            $proposal->update(['status' => 'superseded']);
        }

        // The waiting time runs from the oldest unanswered change, so new ones cannot put it off for ever.
        $oldest = $open->sortBy('asked_at')->first();
        $timing = $oldest === null ? [] : $oldest->only(['asked_at', 'reminded_at', 'escalated_at']);

        return $this->propose($organization, $claimed ? 'representative' : 'staff', 'fields', $ask, $timing) && $claimed;
    }

    /** ROR no longer uses this record. */
    private function retire(Organization $organization, LinkedIdentifier $identifier): void
    {
        $from = $identifier->value;
        $successor = $this->directory->successorOf($from);
        $claimed = $organization->isClaimed();

        if ($successor->id !== null && ! $claimed && LinkedIdentifier::holderOf('ror', $successor->id) === null) {
            $this->move($organization, $successor->id);
            $this->propose($organization, 'staff', 'moved', ['from' => $from, 'to' => $successor->id]);
            $this->done['references_moved']++;

            return;
        }

        $candidates = $successor->id !== null ? [$successor->id] : $successor->candidates;
        $asked = $candidates === []
            ? $this->propose($organization, 'staff', 'retired', ['from' => $from])
            : $this->propose($organization, 'staff', 'successor', ['from' => $from, 'candidates' => $candidates]);

        if ($asked && $claimed) {
            $this->notifyRepresentatives($organization, 'ROR retired the record of '.$organization->official_name, 'ROR no longer uses the ROR ID on this page. Our staff will review it. You do not need to do anything.');
        }
    }

    /** Gives the organization another ROR ID and takes over its details. The old ID stays in the audit log. */
    public function move(Organization $organization, string $to, ?int $actorUserId = null): void
    {
        DB::transaction(function () use ($organization, $to, $actorUserId): void {
            $identifier = LinkedIdentifier::query()->where('organization_id', $organization->id)->where('type', 'ror')->whereNotNull('exclusive_key')->lockForUpdate()->firstOrFail();
            $from = $identifier->value;
            $identifier->update(['value' => $to, 'exclusive_key' => LinkedIdentifier::exclusiveKey('ror', $to)]);
            $this->audit->record('organization.ror_id_moved', $organization, ['from' => $from, 'to' => $to], $actorUserId);
        });

        $record = $this->directory->find($to);
        if ($record !== null) {
            $this->bringUpToDate($organization, $record);
        }
    }

    /**
     * Records a question once. The same question is not asked again after an answer.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $timing
     */
    private function propose(Organization $organization, string $audience, string $kind, array $changes, array $timing = []): bool
    {
        ksort($changes);
        $hash = hash('sha256', $kind.json_encode($changes, JSON_THROW_ON_ERROR));
        $known = RorUpdateProposal::query()->where('organization_id', $organization->id)->where('changes_hash', $hash)
            // Field values can change away and back, and ror_values already stops repeats.
            ->where('status', $kind === 'fields' ? '=' : '!=', $kind === 'fields' ? 'pending' : 'superseded')->exists();
        if ($known) {
            return false;
        }

        RorUpdateProposal::query()->create($timing + [
            'asked_at' => now(),
            'organization_id' => $organization->id, 'audience' => $audience, 'kind' => $kind, 'changes' => $changes, 'changes_hash' => $hash,
        ]);
        $this->done[$audience === 'staff' ? 'for_review' : 'prompts_sent']++;

        return true;
    }

    public function notifyRepresentatives(Organization $organization, string $title, string $line): void
    {
        $users = User::query()->whereIn('id', OrganizationMember::query()->where('organization_id', $organization->id)->whereIn('role', ['owner', 'admin', 'editor'])->select('user_id'))->get();
        Notification::send($users, new PlatformNotice('organization_update', $title, [$line], 'Open the workspace', route('app.org.show', $organization->ulid)));
    }
}
