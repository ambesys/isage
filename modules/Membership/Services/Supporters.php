<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Membership\Models\Supporter;
use Modules\Membership\Models\SupporterPayment;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Platform\Services\Audit;

/**
 * The optional supporting membership: a discount at partner journals and nothing else. It never
 * touches the ID, the certificate, checks or places in lists. Members pay at the payment provider
 * and enter the transaction ID here; staff compare the two.
 */
class Supporters
{
    /** Without letters and digits that look alike. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(private readonly Audit $audit) {}

    /** Nobody can pay before there is a discount to use. */
    public function isOpen(): bool
    {
        return (bool) settings('supporters.open') && PartnerOffer::query()->running()->exists();
    }

    /** @return array<int, array{key: string, name: string, price: int, url: string}> */
    public function plans(): array
    {
        return array_values(array_filter(array_map(fn (string $key) => [
            'key' => $key, 'name' => SupporterPayment::PLANS[$key], 'price' => (int) settings("supporters.{$key}_price"), 'url' => (string) settings("supporters.{$key}_url"),
        ], array_keys(SupporterPayment::PLANS)), fn (array $plan) => $plan['url'] !== ''));
    }

    public function running(int $userId): ?SupporterPayment
    {
        return SupporterPayment::query()->running()->whereHas('supporter', fn ($q) => $q->where('user_id', $userId))
            ->orderByRaw('ends_on is null desc')->orderByDesc('ends_on')->first();
    }

    public function report(User $member, string $plan, string $reference): SupporterPayment
    {
        return DB::transaction(function () use ($member, $plan, $reference): SupporterPayment {
            User::query()->whereKey($member->id)->lockForUpdate()->first();
            $supporter = Supporter::query()->firstWhere('user_id', $member->id) ?? Supporter::query()->create(['user_id' => $member->id, 'code' => $this->newCode()]);
            if (SupporterPayment::query()->where('reference', $reference)->exists()) {
                $this->fail('reference', 'This transaction ID was already entered. If you think this is wrong, please contact us.');
            }
            if ($supporter->payments()->where('status', 'reported')->exists()) {
                $this->fail('reference', 'We are still checking the payment you told us about.');
            }

            return $supporter->payments()->create(['plan' => $plan, 'reference' => $reference, 'status' => 'reported']);
        }, attempts: 3);
    }

    public function confirm(SupporterPayment $payment, User $staff): void
    {
        $this->decide($payment, $staff, 'reported', function (SupporterPayment $payment): array {
            // A renewal starts when the running year ends.
            $last = $payment->supporter->payments()->where('status', 'confirmed')->max('ends_on');
            $start = $last !== null && today()->lte($last) ? today()->parse($last)->addDay() : today();

            return $payment->plan === 'life'
                ? ['status' => 'confirmed', 'starts_on' => today(), 'ends_on' => null]
                : ['status' => 'confirmed', 'starts_on' => $start, 'ends_on' => $start->copy()->addYearNoOverflow()->subDay()];
        });
        $this->tell($payment, 'Thank you for your support', ['We have confirmed your payment. Your discount code for partner journals is on your supporter page.']);
    }

    public function decline(SupporterPayment $payment, User $staff, string $reason): void
    {
        $this->decide($payment, $staff, 'reported', fn (): array => ['status' => 'declined', 'reason' => $reason]);
        $this->tell($payment, 'We could not confirm your payment', [$reason, 'If you did pay, please contact us.']);
    }

    /** After a refund, for example. */
    public function end(SupporterPayment $payment, User $staff, string $reason): void
    {
        $this->decide($payment, $staff, 'confirmed', fn (): array => ['status' => 'ended', 'reason' => $reason]);
        $this->tell($payment, 'Your supporting membership has ended', [$reason, 'Your membership, profile and certificate stay as they are.']);
    }

    /** Replaces a code that others may know. */
    public function replaceCode(User $member): void
    {
        $supporter = Supporter::query()->where('user_id', $member->id)->firstOrFail();
        $supporter->update(['code' => $this->newCode()]);
        $this->audit->record('supporter.code_replaced', $member);
    }

    /** Whether a code gives a discount today. Never says whose code it is. */
    public function accepts(string $code): bool
    {
        $code = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
        $supporter = strlen($code) === 12 ? Supporter::query()->with('user')->firstWhere('code', $code) : null;
        if ($supporter === null || ! $supporter->user->isActive() || $this->running($supporter->user_id) === null) {
            return false;
        }
        if ($supporter->first_checked_at === null) {
            $supporter->forceFill(['first_checked_at' => now()])->save();
        }

        return true;
    }

    /** @param  callable(SupporterPayment): array<string, mixed>  $changes */
    private function decide(SupporterPayment $payment, User $staff, string $from, callable $changes): void
    {
        DB::transaction(function () use ($payment, $staff, $from, $changes): void {
            Supporter::query()->whereKey($payment->supporter_id)->lockForUpdate()->first();
            $payment->refresh();
            if ($payment->status !== $from) {
                $this->fail('payment', 'This payment was changed in the meantime. Please look at the list again.');
            }
            if ($payment->supporter->user_id === $staff->id) {
                $this->fail('payment', 'This is your own payment, so another member of staff must decide.');
            }
            $payment->update($changes($payment) + ['decided_by' => $staff->id, 'decided_at' => now()]);
            $this->audit->record('supporter.'.$payment->status, $payment->supporter->user, array_filter(['payment' => $payment->ulid, 'plan' => $payment->plan, 'reason' => $payment->reason]), $staff->id, 'admin');
        }, attempts: 3);
    }

    /** @param  array<int, string>  $lines */
    private function tell(SupporterPayment $payment, string $title, array $lines): void
    {
        $payment->supporter->user->notify(new PlatformNotice('account_status', $title, $lines, 'Open your supporter page', route('app.supporter')));
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Supporter::query()->where('code', $code)->exists());

        return $code;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
