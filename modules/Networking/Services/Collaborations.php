<?php

namespace Modules\Networking\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Shared\Enums\Visibility;

/**
 * Collaboration requests. Staff check a member's first one. After that the
 * member's posts appear straight away, until staff return one: then the next
 * ones are checked again until staff accept one.
 */
class Collaborations
{
    /** Without a deadline a post ends after this time, so the list stays current. */
    public const DAYS_OPEN = 180;

    public const MAX_AT_ONCE = 5;

    public const MAX_SUBJECTS = 3;

    public function __construct(private readonly BlockChecker $blocks, private readonly Audit $audit) {}

    /**
     * The posts this visitor or member may see. The same rules as for the author's
     * profile apply, because a post always names its author.
     *
     * @return Builder<CollaborationRequest>
     */
    public function visibleTo(?User $viewer): Builder
    {
        $member = $viewer !== null && $viewer->isActive() && $viewer->hasVerifiedEmail();
        $levels = $member ? [Visibility::Public, Visibility::Members] : [Visibility::Public];

        return CollaborationRequest::query()->running()->whereIn('visibility', $levels)
            ->whereHas('author', fn (Builder $q) => $q->where('status', AccountStatus::Active)->whereNotNull('email_verified_at'))
            ->whereHas('profile', fn (Builder $q) => $q->whereNull('hidden_at')->whereIn('visibility', $levels))
            ->when($viewer !== null, fn (Builder $q) => $q->whereNotIn('user_id', $this->blocks->hiddenFrom((int) $viewer?->id)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $subjects  slugs, the main one first
     */
    public function post(User $author, array $data, array $subjects): CollaborationRequest
    {
        $post = (new CollaborationRequest)->fill($data);
        $post->user_id = $author->id;
        $post->adult_confirmed_at = now();

        return $this->save($post, $author, $subjects);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $subjects
     */
    public function change(CollaborationRequest $post, User $author, array $data, array $subjects): CollaborationRequest
    {
        return $this->save($post->fill($data), $author, $subjects);
    }

    public function close(CollaborationRequest $post): void
    {
        if ($post->status === 'open') {
            $post->forceFill(['status' => 'closed'])->save();
        }
    }

    public function reopen(CollaborationRequest $post, User $author): void
    {
        if (! in_array($post->state(), ['closed', 'ended'], true)) {
            return;
        }
        if ($post->deadline !== null && $post->deadline->endOfDay()->isPast()) {
            throw ValidationException::withMessages(['post' => 'The deadline has passed. Edit the request and choose a new one first.']);
        }
        $post->published_at = null;
        $this->submit($post, $author);
    }

    /** Staff found nothing wrong. From now on this member's posts appear straight away. */
    public function accept(CollaborationRequest $post, User $staff, string $read): void
    {
        $this->decide($post, $staff, $read, ['pending'], function (CollaborationRequest $post): void {
            $post->staff_note = null;
            $this->publish($post);
            DB::table('collaboration_trusted_authors')->insertOrIgnore(['user_id' => $post->user_id, 'since' => now()]);
        });
        $post->author->notify(new PlatformNotice('collaboration_check', 'Your collaboration request is online', ['"'.$post->title.'" can now be found by others.'], 'See your requests', route('app.network.collaborations')));
    }

    /** Staff take a post back, before or after it appeared. The author can change it and send it again. */
    public function return(CollaborationRequest $post, User $staff, string $read, string $note): void
    {
        $this->decide($post, $staff, $read, ['pending', 'open'], function (CollaborationRequest $post) use ($note): void {
            $post->forceFill(['status' => 'returned', 'staff_note' => $note, 'published_at' => null, 'expires_at' => null])->save();
            DB::table('collaboration_trusted_authors')->where('user_id', $post->user_id)->delete();
        });
        $post->author->notify(new PlatformNotice('collaboration_check', 'Please change your collaboration request', ['Our staff looked at "'.$post->title.'". Nobody else can see it now.', 'Reason: '.$note, 'You can change it and send it to us again.'], 'Change the request', route('app.network.collaborations.edit', $post->ulid)));
    }

    /** @param array<int, string> $subjects */
    private function save(CollaborationRequest $post, User $author, array $subjects): CollaborationRequest
    {
        $slugs = array_values(array_unique($subjects));
        $ids = SubjectArea::query()->whereIn('slug', $slugs)->where('level', '>=', SubjectArea::FIELD)->pluck('id', 'slug');
        if ($ids->count() !== count($slugs)) {
            throw ValidationException::withMessages(['subjects' => 'Choose subjects from the list.']);
        }

        DB::transaction(function () use ($post, $author, $slugs, $ids): void {
            if ($post->status === 'closed') {
                $post->save(); // stays closed until the author opens it again
            } else {
                $this->submit($post, $author);
            }
            $post->subjects()->sync(collect($slugs)->mapWithKeys(fn (string $slug, int $i) => [$ids[$slug] => ['sort_order' => $i]])->all());
        });

        return $post;
    }

    private function submit(CollaborationRequest $post, User $author): void
    {
        if (! $post->isRunning() && $post->status !== 'pending') {
            $this->room($author);
        }
        if ($author->can('moderation.act') || DB::table('collaboration_trusted_authors')->where('user_id', $author->id)->exists()) {
            $this->publish($post);

            return;
        }
        $waiting = $post->exists && $post->getOriginal('status') === 'pending';
        $post->forceFill(['status' => 'pending', 'expires_at' => null])->save();
        if (! $waiting) {
            Notification::send(User::permission('moderation.act')->whereKeyNot($author->id)->get(),
                new PlatformNotice('collaboration_queue', 'A collaboration request needs a check', ['It appears on the site after someone accepts it.'], 'Check the request', route('admin.collaborations.index')));
        }
    }

    private function publish(CollaborationRequest $post): void
    {
        $post->published_at ??= now();
        $post->expires_at = $post->deadline?->copy()->endOfDay() ?? Carbon::parse($post->published_at)->addDays(self::DAYS_OPEN);
        $post->status = 'open';
        $post->save();
    }

    /**
     * @param  string  $read  the fingerprint of the text that the staff member saw
     * @param  array<int, string>  $from
     * @param  \Closure(CollaborationRequest): void  $change
     */
    private function decide(CollaborationRequest $post, User $staff, string $read, array $from, \Closure $change): void
    {
        DB::transaction(function () use ($post, $staff, $read, $from, $change): void {
            $fresh = CollaborationRequest::query()->lockForUpdate()->findOrFail($post->id);
            if (! in_array($fresh->status, $from, true) || $fresh->fingerprint() !== $read) {
                throw ValidationException::withMessages(['post' => 'This request has changed in the meantime. Please look at it again.']);
            }
            $change($fresh);
            $this->audit->record($fresh->status === 'open' ? 'collaboration.accepted' : 'collaboration.returned', $fresh, [], $staff->id, 'admin');
        });
    }

    private function room(User $author): void
    {
        $open = CollaborationRequest::query()->where('user_id', $author->id)->where(fn (Builder $q) => $q->where('status', 'pending')->orWhere(fn (Builder $q) => $q->running()))->count();
        if ($open >= self::MAX_AT_ONCE) {
            throw ValidationException::withMessages(['post' => 'You can have '.self::MAX_AT_ONCE.' open requests. Close one first.']);
        }
    }
}
