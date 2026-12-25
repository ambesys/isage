<?php

namespace Modules\Platform\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        $log = AuditLog::query()->create([
            'actor_user_id' => $actorUserId,
            'actor_type' => $actorType ?? ($actorUserId ? 'user' : 'system'),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
        ]);

        // Kept apart from the entry so it can be deleted after 90 days.
        if ($ip = $request?->ip()) {
            DB::table('audit_log_ips')->insert([
                'audit_log_id' => $log->getKey(),
                'ip_hash' => hash_hmac('sha256', $ip, (string) config('app.key')),
                'created_at' => $log->getAttribute('created_at'),
            ]);
        }

        return $log;
    }
}
