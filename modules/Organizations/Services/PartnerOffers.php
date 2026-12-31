<?php

namespace Modules\Organizations\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Platform\Services\Audit;

/**
 * Partner journals: free to join, and the same terms for every journal and publisher.
 * An organization has at most one offer that waits and one that is approved.
 */
class PartnerOffers
{
    /** Membership codes of the types that charge publication fees: journals and publishers. */
    private const CODES = ['JR', 'PB'];

    public function __construct(private readonly Audit $audit) {}

    public static function open(Organization $organization): bool
    {
        return in_array($organization->type->membership_code, self::CODES, true);
    }

    /** @param  array{discount_percent: int, applies_to: string, conditions?: string|null, ends_on: string}  $data */
    public function submit(Organization $organization, User $by, array $data): PartnerOffer
    {
        return $this->locked($organization->id, function () use ($organization, $by, $data): PartnerOffer {
            $this->with($organization, 'submitted')->update(['status' => 'withdrawn']);
            $offer = PartnerOffer::query()->create($data + ['organization_id' => $organization->id, 'submitted_by' => $by->id, 'status' => 'submitted']);
            $this->audit->record('partner_offer.submitted', $organization, ['offer' => $offer->ulid, 'discount' => $offer->discount_percent]);

            return $offer;
        });
    }

    /** By the organization itself. Takes effect at once. */
    public function stop(Organization $organization, PartnerOffer $offer): void
    {
        $this->locked($organization->id, function () use ($organization, $offer): void {
            $offer->refresh();
            $to = ['submitted' => 'withdrawn', 'approved' => 'ended'][$offer->status] ?? $this->fail('This offer is no longer open.');
            $offer->update(['status' => $to]);
            $this->audit->record('partner_offer.'.$to, $organization, ['offer' => $offer->ulid]);
        });
    }

    public function approve(PartnerOffer $offer, User $staff, bool $connected): void
    {
        $this->decide($offer, $staff, 'submitted', function () use ($offer, $connected): array {
            if ($offer->isOver()) {
                $this->fail('The last day of this offer has passed. Decline it, so the journal can send a new one.');
            }
            // The new version takes the place of the running one.
            $this->with($offer->organization, 'approved')->update(['status' => 'ended']);

            return ['status' => 'approved', 'is_connected' => $connected];
        });
        $this->tell($offer, 'is now a partner', ['Your offer is on the public list of partner journals until '.$offer->ends_on->isoFormat('D MMMM YYYY').'.', 'You can change or end it at any time.']);
    }

    public function decline(PartnerOffer $offer, User $staff, string $reason): void
    {
        $this->decide($offer, $staff, 'submitted', fn (): array => ['status' => 'declined', 'decision_reason' => $reason]);
        $this->tell($offer, 'partner offer needs a change', ['We could not accept the offer: '.$reason, 'You can send a new one.']);
    }

    public function remove(PartnerOffer $offer, User $staff, string $reason): void
    {
        $this->decide($offer, $staff, 'approved', fn (): array => ['status' => 'ended', 'decision_reason' => $reason]);
        $this->tell($offer, 'partner offer was ended', ['Our staff removed the offer from the public list: '.$reason, 'If this is wrong, please contact us.']);
    }

    /** Nobody decides about an organization they represent. */
    public function hasInterest(PartnerOffer $offer, User $staff): bool
    {
        return $offer->submitted_by === $staff->id || $offer->organization->roleOf($staff) !== null;
    }

    /** Two pages became one: the kept page's own offers win. */
    public function moveTo(Organization $kept, Organization $duplicate): void
    {
        foreach (['submitted' => 'withdrawn', 'approved' => 'ended'] as $status => $closed) {
            if ($this->with($kept, $status)->exists()) {
                $this->with($duplicate, $status)->update(['status' => $closed]);
            }
        }
        PartnerOffer::query()->where('organization_id', $duplicate->id)->update(['organization_id' => $kept->id]);
    }

    /** @param  Closure(): array<string, mixed>  $changes */
    private function decide(PartnerOffer $offer, User $staff, string $from, Closure $changes): void
    {
        $this->locked($offer->organization_id, function () use ($offer, $staff, $from, $changes): void {
            $offer->refresh();
            if ($offer->status !== $from) {
                $this->fail('This offer was changed in the meantime. Please look at the list again.');
            }
            if ($this->hasInterest($offer, $staff)) {
                $this->fail('You represent this organization, so another member of staff must decide.');
            }
            $offer->update($changes() + ['decided_by' => $staff->id, 'decided_at' => now()]);
            $this->audit->record('partner_offer.'.$offer->status, $offer->organization, array_filter([
                'offer' => $offer->ulid, 'reason' => $offer->decision_reason, 'connected' => $offer->is_connected,
            ], fn ($v) => $v !== null), $staff->id, 'admin');
        });
    }

    /** @param  array<int, string>  $lines */
    private function tell(PartnerOffer $offer, string $what, array $lines): void
    {
        $organization = $offer->organization;
        $managers = OrganizationMember::query()->where('organization_id', $organization->id)->whereIn('role', ['owner', 'admin'])->select('user_id');
        Notification::send(User::query()->whereIn('id', $managers)->get(), new PlatformNotice(
            'organization_update', $organization->official_name.': '.$what, $lines, 'Open the partner offer', route('app.org.partner', $organization->ulid),
        ));
    }

    /** @return Builder<PartnerOffer> */
    private function with(Organization $organization, string $status): Builder
    {
        return PartnerOffer::query()->where('organization_id', $organization->id)->where('status', $status);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function locked(int $organizationId, Closure $work): mixed
    {
        return DB::transaction(function () use ($organizationId, $work): mixed {
            Organization::withTrashed()->whereKey($organizationId)->lockForUpdate()->first();

            return $work();
        }, attempts: 3);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['offer' => $message]);
    }
}
