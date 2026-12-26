<?php

namespace Modules\Moderation\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Support\Reasons;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/** The reported member never learns who sent the report, or that there was one, unless staff act. */
class ReportMember
{
    public function __construct(private readonly ProfileVisibility $visibility) {}

    /** @param array{kind: string, title: string, text: string}|null $post when the report is about something the member wrote */
    public function handle(User $reporter, IndividualProfile $profile, ViewerContext $viewer, string $reason, string $details, ?array $post = null): void
    {
        $new = DB::transaction(function () use ($reporter, $profile, $viewer, $reason, $details, $post): ?ModerationCase {
            User::query()->lockForUpdate()->findOrFail($profile->user_id); // two reports at once must share one case
            $case = ModerationCase::query()->where('user_id', $profile->user_id)->where('status', 'open')->first();
            if ($case?->reports()->where('reporter_id', $reporter->id)->exists()) {
                throw ValidationException::withMessages(['details' => 'You already reported this member. Our staff will look at it.']);
            }

            $opened = $case === null;
            $case ??= new ModerationCase(['user_id' => $profile->user_id]);
            $case->is_urgent = $case->is_urgent || in_array($reason, Reasons::URGENT, true);
            $case->save();
            $case->reports()->create(['reporter_id' => $reporter->id, 'reason' => $reason, 'details' => $details, 'snapshot' => $this->snapshot($viewer, $profile) + ($post === null ? [] : ['post' => ['kind' => $post['kind'], 'title' => $post['title'], 'text' => $post['text']]])]);

            return $opened ? $case : null;
        });

        if ($new !== null) {
            // Without the name: staff open the case to see who it is about.
            Notification::send(
                User::permission('moderation.act')->whereKeyNot([$profile->user_id, $reporter->id])->get(),
                new PlatformNotice('moderation_queue', $new->is_urgent ? 'Urgent: a member was reported' : 'A member was reported', ['Reason: '.Reasons::LABELS[$reason].'.'], 'Open the case', route('admin.moderation.show', $new)),
            );
        }
    }

    /**
     * What the reporter could see, because the member may change it afterwards.
     *
     * @return array{name: string, headline: string|null, about: string|null}
     */
    private function snapshot(ViewerContext $viewer, IndividualProfile $profile): array
    {
        return ['name' => $profile->display_name, 'headline' => $profile->headline, 'about' => $this->visibility->canViewSection($viewer, $profile, 'about') ? $profile->bio : null];
    }
}
