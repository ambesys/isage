<?php

namespace Modules\Networking\Services;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/**
 * Answers to collaboration requests, between adults only. When the author
 * accepts, the two see each other's e-mail address. Both are told before.
 */
class CollaborationReplies
{
    public function __construct(
        private readonly Collaborations $collaborations,
        private readonly Connections $connections,
        private readonly Blocks $blocks,
        private readonly ProfileVisibility $visibility,
    ) {}

    /** Why the member cannot reply right now, in words for that member. */
    public function obstacle(User $sender, CollaborationRequest $post): ?string
    {
        return $this->seenBy($post->author, $sender->id) === null
            ? 'The author cannot see your profile, so they would not know who is asking. Make your profile visible to members first.' : null;
    }

    public function send(User $sender, CollaborationRequest $post, string $message): void
    {
        $this->connections->alone($sender->id, $post->user_id, function () use ($sender, $post, $message): void {
            $gone = $post->user_id === $sender->id || $this->collaborations->visibleTo($sender)->whereKey($post->id)->doesntExist()
                || $this->blocks->has($sender->id, $post->user_id) || $this->blocks->has($post->user_id, $sender->id);
            $problem = $gone ? 'This request is no longer open.' : $this->obstacle($sender, $post);
            if ($problem === null && CollaborationReply::query()->where('collaboration_request_id', $post->id)->where('user_id', $sender->id)->exists()) {
                $problem = 'You already replied to this request.';
            }
            if ($problem !== null) {
                throw ValidationException::withMessages(['message' => $problem]);
            }
            $reply = new CollaborationReply(['message' => $message]);
            $reply->forceFill(['collaboration_request_id' => $post->id, 'user_id' => $sender->id, 'status' => 'sent', 'adult_confirmed_at' => now()])->save();
        });
        $post->author->notify(new PlatformNotice('collaboration_reply', 'Someone replied to your collaboration request', ['Your request: "'.$post->title.'".'], 'Read the reply', route('app.network.collaborations.replies', $post->ulid)));
    }

    /** @return bool false when the reply is gone or already answered, or the author cannot see who sent it */
    public function answer(User $author, CollaborationReply $reply, bool $yes): bool
    {
        $done = $this->connections->alone($author->id, $reply->user_id, function () use ($author, $reply, $yes): bool {
            if ($yes && ($reply->post->status === 'returned' || $this->seenBy($author, $reply->user_id) === null)) {
                return false;
            }

            return CollaborationReply::query()->whereKey($reply->id)->where('status', 'sent')->update(['status' => $yes ? 'accepted' : 'declined', 'answered_at' => now()]) === 1;
        });
        if ($done) {
            $reply->sender->notify($yes
                ? new PlatformNotice('collaboration_answer', 'Your reply was accepted', ['Request: "'.$reply->post->title.'".', 'You can now see each other\'s e-mail address.'], 'See the address', route('app.network.collaborations'))
                : new PlatformNotice('collaboration_answer', 'An answer to your reply', ['The author of "'.$reply->post->title.'" decided not to go ahead with you this time.'], 'See your replies', route('app.network.collaborations')));
        }

        return $done;
    }

    public function withdraw(User $sender, string $ulid): bool
    {
        return CollaborationReply::query()->where('user_id', $sender->id)->where('ulid', $ulid)->where('status', 'sent')->update(['status' => 'withdrawn']) === 1;
    }

    /** The other member's profile, or null when this member may not see it (any more). */
    public function seenBy(User $viewer, int $otherId): ?IndividualProfile
    {
        $profile = IndividualProfile::query()->with('user')->where('user_id', $otherId)->first();

        return $profile !== null && $this->visibility->canViewProfile(ViewerContext::for($viewer, $profile), $profile) ? $profile : null;
    }
}
