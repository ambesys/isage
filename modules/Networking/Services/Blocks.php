<?php

namespace Modules\Networking\Services;

use Illuminate\Support\Facades\DB;
use Modules\Networking\Models\CollaborationReply;
use Modules\Profiles\Contracts\BlockChecker;

/** Who blocked whom. The blocked member is never told, and staff do not see it. */
class Blocks implements BlockChecker
{
    /** @var array<int, array<int, int>> for this request, because one page can ask about many members */
    private array $known = [];

    public function __construct(private readonly Follows $follows, private readonly Connections $connections) {}

    public function hiddenFrom(int $userId): array
    {
        return $this->known[$userId] ??= DB::table('blocks')->where('blocker_id', $userId)->pluck('blocked_id')
            ->merge(DB::table('blocks')->where('blocked_id', $userId)->pluck('blocker_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function has(int $blockerId, int $blockedId): bool
    {
        return DB::table('blocks')->where('blocker_id', $blockerId)->where('blocked_id', $blockedId)->exists();
    }

    public function block(int $blockerId, int $blockedId): void
    {
        if ($blockerId === $blockedId) {
            throw new \InvalidArgumentException('Members cannot block themselves.');
        }
        $this->connections->alone($blockerId, $blockedId, function () use ($blockerId, $blockedId): void {
            DB::table('blocks')->insertOrIgnore(['blocker_id' => $blockerId, 'blocked_id' => $blockedId, 'created_at' => now()]);
            $this->follows->separate($blockerId, $blockedId);
            $this->connections->separate($blockerId, $blockedId);
            CollaborationReply::query()->between($blockerId, $blockedId)->delete();
        });
        $this->known = [];
    }

    public function unblock(int $blockerId, int $blockedId): void
    {
        DB::table('blocks')->where('blocker_id', $blockerId)->where('blocked_id', $blockedId)->delete();
        $this->known = [];
    }
}
