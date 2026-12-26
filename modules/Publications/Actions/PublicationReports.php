<?php

namespace Modules\Publications\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Models\PublicationReport;

/** Members report problems; staff decide. The member who is reported never learns who did it. */
class PublicationReports
{
    public function __construct(private readonly ManagePublications $publications, private readonly Audit $audit) {}

    public function submit(User $user, Publication $publication, string $kind, ?PublicationClaim $claim, string $message): void
    {
        if ($claim?->user_id === $user->id) {
            throw ValidationException::withMessages(['member' => 'This is your own entry. You can remove it under Publications.']);
        }
        $open = PublicationReport::query()->where('publication_id', $publication->id)->where('reporter_user_id', $user->id)->where('kind', $kind)
            ->where('publication_claim_id', $claim?->id)->where('status', 'open')->exists();
        if ($open) {
            throw ValidationException::withMessages(['message' => 'You already reported this. Our staff will look at it.']);
        }

        $report = PublicationReport::query()->create(['publication_id' => $publication->id, 'publication_claim_id' => $claim?->id, 'reporter_user_id' => $user->id, 'kind' => $kind, 'message' => $message]);
        $this->audit->record('publication.reported', $publication, ['report' => $report->ulid, 'kind' => $kind], $user->id);
    }

    public function dismiss(PublicationReport $report, User $staff, string $note): void
    {
        $this->decide($report, $staff, 'dismissed', $note);
    }

    /** Takes the details from the registry again. */
    public function refresh(PublicationReport $report, User $staff): void
    {
        $this->guard($report, $staff);
        $this->publications->refresh($report->publication);
        $this->decide($report, $staff, 'resolved', 'We updated the details from the registry.');
    }

    /** Hides the reported entry. It stays with the member, so it cannot simply be added again. */
    public function hide(PublicationReport $report, User $staff, string $note): void
    {
        DB::transaction(function () use ($report, $staff, $note): void {
            $this->guard($report, $staff);
            Publication::query()->lockForUpdate()->findOrFail($report->publication_id);
            $claim = PublicationClaim::query()->with('user')->find($report->publication_claim_id);
            if ($claim === null && $report->publication->isTyped()) {
                $claim = PublicationClaim::query()->with('user')->where('publication_id', $report->publication_id)->sole(); // whoever typed the wrong details
            }
            if ($claim === null) {
                throw ValidationException::withMessages(['report' => 'This report is not about a member.']);
            }
            if ($claim->status === 'confirmed') {
                throw ValidationException::withMessages(['report' => 'Staff confirmed this authorship. Revoke the verification first.']);
            }

            $claim->forceFill(['status' => 'rejected', 'note' => $note])->save();
            $this->decide($report, $staff, 'resolved', 'We hid the entry.');
            $claim->user->notify(new PlatformNotice('verification_update', 'A publication on your profile was hidden', [
                'Our staff hid "'.$report->publication->title.'" on your profile. Reason: '.$note,
                $report->publication->isTyped() ? 'Correct the details if they are wrong. Then ask us to check it.' : 'If this is your work, ask us to check it.',
            ], 'Open publications', route('app.publications.index')));
        });
    }

    public static function conflict(PublicationReport $report, User $staff): ?string
    {
        return match (true) {
            $report->reporter_user_id === $staff->id => 'You reported this, so a colleague must decide.',
            PublicationClaim::query()->where('publication_id', $report->publication_id)->where('user_id', $staff->id)->exists() => 'You list this publication yourself, so a colleague must decide.',
            default => null,
        };
    }

    private function guard(PublicationReport $report, User $staff): void
    {
        $conflict = $report->status === 'open' ? self::conflict($report, $staff) : 'This report has already been decided.';
        if ($conflict !== null) {
            throw ValidationException::withMessages(['report' => $conflict]);
        }
    }

    private function decide(PublicationReport $report, User $staff, string $status, string $note): void
    {
        DB::transaction(function () use ($report, $staff, $status, $note): void {
            $report = PublicationReport::query()->with(['publication', 'reporter'])->lockForUpdate()->findOrFail($report->id);
            $this->guard($report, $staff);
            $report->forceFill(['status' => $status, 'decision_note' => $note, 'decided_by' => $staff->id, 'decided_at' => now()])->save();
            $this->audit->record("publication.report_{$status}", $report->publication, ['report' => $report->ulid, 'kind' => $report->kind], $staff->id, 'admin');
            $report->reporter->notify(new PlatformNotice('verification_update', 'We checked your report', ['Your report about "'.$report->publication->title.'": '.$note]));
        });
    }
}
