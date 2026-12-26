<?php

namespace Modules\Moderation\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\ChangeAccountStatus;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Support\Reasons;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Models\IndividualProfile;

/**
 * Everything staff decide about a member. The member is always told what was
 * decided and why, and can appeal each decision once. Who reported them is
 * never in a message or in the audit log.
 */
class DecideCases
{
    public function __construct(private readonly ChangeAccountStatus $accounts, private readonly Audit $audit) {}

    public function decide(ModerationCase $case, User $staff, string $outcome, ?string $reason, ?string $memberNote, ?string $internalNote): void
    {
        DB::transaction(function () use ($case, $staff, $outcome, $reason, $memberNote, $internalNote): void {
            $case = $this->locked($case);
            $this->refuse($case->status !== 'open' ? 'A colleague already decided this case.' : $this->conflict($case, $staff));
            $this->refuse($outcome === 'suspend' && ! $staff->can('members.suspend') ? 'You may not suspend accounts. Ask a colleague who can.' : null);

            $case->internal_note = $internalNote;
            $this->close($case, $staff, $outcome, $outcome === 'none' ? null : $reason, $outcome === 'none' ? null : $memberNote);

            foreach ($case->reports()->with('reporter')->get() as $report) {
                $report->reporter?->notify(new PlatformNotice('report_result', 'We checked your report', [
                    'Thank you for your report about '.$report->snapshot['name'].'.',
                    $outcome === 'none' ? 'We found nothing that breaks our community guidelines.' : 'We took action. We do not share the details, to protect the privacy of the member.',
                ]));
            }
        });
    }

    /** Staff suspend an account without a report. */
    public function suspend(User $member, User $staff, string $note): void
    {
        DB::transaction(function () use ($member, $staff, $note): void {
            User::query()->lockForUpdate()->findOrFail($member->id);
            $this->close(new ModerationCase(['user_id' => $member->id]), $staff, 'suspend', 'other', $note);
        });
    }

    /** Staff restore an account outside a case. */
    public function restore(User $member, User $staff, string $note): void
    {
        DB::transaction(function () use ($member, $staff, $note): void {
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $cases = ModerationCase::query()->where('user_id', $member->id)->where('outcome', 'suspend')->whereNull('lifted_at')->get();
            $this->refuse($member->status === AccountStatus::Suspended ? null : 'This account is not suspended.');
            $this->accounts->handle($member, AccountStatus::Active, $note, $staff);
            $cases->each(fn (ModerationCase $case) => $this->takeBack($case, $staff, $note));
            $this->tellRestored($member, $note);
        });
    }

    /** Staff take a decision back, for example because the member corrected the profile. */
    public function lift(ModerationCase $case, User $staff, string $note): void
    {
        DB::transaction(function () use ($case, $staff, $note): void {
            $case = $this->locked($case);
            $this->refuse($case->stands() ? $this->conflict($case, $staff) : 'This decision no longer applies.');
            $this->refuse($case->outcome === 'suspend' && ! $staff->can('members.suspend') ? 'You may not restore accounts. Ask a colleague who can.' : null);
            $this->takeBack($case, $staff, $note);
            $this->tellRestored($case->user, $note);
        });
    }

    public function appeal(ModerationCase $case, string $statement): void
    {
        DB::transaction(function () use ($case, $statement): void {
            $case = $this->locked($case);
            if (! $case->stands() || $case->appeal !== null) {
                throw ValidationException::withMessages(['statement' => 'You cannot appeal this decision any more.']);
            }
            $case->appeal()->create(['statement' => $statement]);
            $this->audit->record('moderation.appealed', $case, [], $case->user_id);
        });
    }

    public function decideAppeal(ModerationCase $case, User $staff, bool $accept, string $note): void
    {
        DB::transaction(function () use ($case, $staff, $accept, $note): void {
            $case = $this->locked($case);
            $this->refuse($case->appeal?->status !== 'open' ? 'There is no open appeal.' : $this->appealConflict($case, $staff));

            if ($accept) {
                $this->takeBack($case, $staff, $note);
            } else {
                $case->appeal->forceFill(['status' => 'rejected', 'note' => $note, 'decided_by' => $staff->id, 'decided_at' => now()])->save();
            }
            $this->audit->record('moderation.appeal_'.($accept ? 'accepted' : 'rejected'), $case, [], $staff->id, 'admin');
            $case->user->notify(new PlatformNotice('moderation_decision', $accept ? 'We accepted your appeal' : 'We did not accept your appeal', [
                $accept ? 'We took our decision back.' : 'We looked at our decision again, and it stays.',
                'Reason: '.$note,
            ], 'See the decision', route('app.decisions')));
        });
    }

    public function conflict(ModerationCase $case, User $staff): ?string
    {
        return match (true) {
            $case->user_id === $staff->id => 'This case is about you.',
            $case->user->hasRole('super_admin') && ! $staff->hasRole('super_admin') => 'Only a Super Administrator can decide about this member.',
            $case->reports()->where('reporter_id', $staff->id)->exists() && $this->colleague($case, $staff, 'moderation.act') => 'You reported this member, so a colleague must decide.',
            default => null,
        };
    }

    public function appealConflict(ModerationCase $case, User $staff): ?string
    {
        return $case->decided_by === $staff->id && $this->colleague($case, $staff, 'moderation.decide_appeals')
            ? 'You made this decision, so a colleague must decide about the appeal.'
            : $this->conflict($case, $staff);
    }

    /** With only one person on the team, nobody else could ever decide. */
    private function colleague(ModerationCase $case, User $staff, string $permission): bool
    {
        return User::permission($permission)->whereKeyNot([$staff->id, $case->user_id])
            ->where('status', AccountStatus::Active)->whereNotNull('two_factor_confirmed_at')->exists();
    }

    private function close(ModerationCase $case, User $staff, string $outcome, ?string $reason, ?string $note): void
    {
        $member = User::query()->findOrFail($case->user_id);
        if ($outcome === 'suspend') {
            $this->refuse($member->isActive() || $member->is($staff) ? null : 'This account is not active, so it cannot be suspended.');
            $this->accounts->handle($member, AccountStatus::Suspended, (string) $note, $staff);
        }
        if ($outcome === 'hide') {
            $this->hide($member->id, true);
        }

        $case->forceFill(['status' => 'closed', 'outcome' => $outcome, 'reason' => $reason, 'member_note' => $note, 'decided_by' => $staff->id, 'decided_at' => now()])->save();
        $this->audit->record('moderation.decided', $case, ['outcome' => $outcome, 'reason' => $reason], $staff->id, 'admin');

        $message = match ($outcome) {
            'warn' => ['A warning about your profile', 'Our staff looked at your profile and ask you to change something. Your profile stays visible.'],
            'hide' => ['Your profile is hidden', 'Our staff hid your profile. Only you can see it now. You can still change it.'],
            'suspend' => ['Your account is suspended', 'You can sign in, see your data and download it. You cannot change anything, and nobody else sees your profile.'],
            default => null,
        };
        if ($message !== null) {
            $member->notify(new PlatformNotice('moderation_decision', $message[0], [
                $message[1],
                'Reason: '.Reasons::LABELS[$reason].'. '.$note,
                'If you think this is wrong, you can appeal once.',
            ], 'See the decision', route('app.decisions')));
        }
    }

    private function takeBack(ModerationCase $case, User $staff, string $note): void
    {
        if ($case->outcome === 'suspend' && $case->user->status === AccountStatus::Suspended) {
            $this->accounts->handle($case->user, AccountStatus::Active, $note, $staff);
        }
        if ($case->outcome === 'hide') {
            $this->hide($case->user_id, false);
        }

        $case->forceFill(['lifted_at' => now()])->save();
        if ($case->appeal?->status === 'open') {
            $case->appeal->forceFill(['status' => 'accepted', 'note' => $note, 'decided_by' => $staff->id, 'decided_at' => now()])->save();
        }
        $this->audit->record('moderation.lifted', $case, ['outcome' => $case->outcome], $staff->id, 'admin');
    }

    private function tellRestored(User $member, string $note): void
    {
        $member->notify(new PlatformNotice('moderation_decision', 'We took our decision back', ['Our earlier decision about your account or profile no longer applies.', 'Reason: '.$note], 'See the decision', route('app.decisions')));
    }

    private function hide(int $userId, bool $hidden): void
    {
        IndividualProfile::query()->where('user_id', $userId)->firstOrFail()->forceFill(['hidden_at' => $hidden ? now() : null])->save();
    }

    /** Always the member first and then the case, as when a report arrives. */
    private function locked(ModerationCase $case): ModerationCase
    {
        User::query()->withTrashed()->lockForUpdate()->findOrFail($case->user_id);

        return ModerationCase::query()->lockForUpdate()->findOrFail($case->id);
    }

    private function refuse(?string $why): void
    {
        if ($why !== null) {
            throw ValidationException::withMessages(['case' => $why]);
        }
    }
}
