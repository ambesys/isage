<?php

namespace Modules\Profiles\Support;

use Modules\Identity\Models\User;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Profiles\Models\IndividualProfile;

/**
 * Who is looking at a profile. Built from the real viewer, or explicitly for
 * "preview as" so members can see exactly what others see.
 */
final class ViewerContext
{
    public function __construct(
        public readonly bool $isOwner,
        public readonly bool $isMember,
        public readonly bool $isConnection,
        public readonly ?string $previewAs = null,
        public readonly bool $isBlocked = false,
    ) {}

    public static function for(?User $viewer, IndividualProfile $profile): self
    {
        if (! $viewer) {
            return new self(false, false, false);
        }

        $isOwner = $viewer->id === $profile->user_id;
        $isMember = $viewer->hasVerifiedEmail() && $viewer->isActive();
        $isConnection = ! $isOwner && $isMember && app(ConnectionChecker::class)->connected($viewer->id, $profile->user_id);

        $isBlocked = ! $isOwner && in_array($profile->user_id, app(BlockChecker::class)->hiddenFrom($viewer->id), true);

        return new self($isOwner, $isMember, $isConnection, isBlocked: $isBlocked);
    }

    public static function preview(string $as): self
    {
        return match ($as) {
            'member' => new self(false, true, false, 'member'),
            'connection' => new self(false, true, true, 'connection'),
            default => new self(false, false, false, 'public'),
        };
    }
}
