<?php

namespace Modules\Platform\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Modules\Platform\Models\AuditLog;

/**
 * Writes the append-only audit trail. Pass IDs and field diffs only — never
 * secrets, passwords, documents or free-text personal data.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(string $action, ?Model $subject = null, array $changes = [], ?int $actorUserId = null, ?string $actorType = null): AuditLog
    {
        $actorUserId ??= Auth::id();
        $request = app()->runningInConsole() ? null : request();

        return AuditLog::query()->create([
            'actor_user_id' => $actorUserId,
            'actor_type' => $actorType ?? ($actorUserId ? 'user' : 'system'),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'ip_hash' => $request?->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null,
        ]);
    }
}
