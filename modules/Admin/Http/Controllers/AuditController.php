<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Platform\Models\AuditLog;

class AuditController
{
    public function __invoke(Request $request): Response
    {
        $action = (string) $request->query('action', '');

        $entries = AuditLog::query()
            ->when($action !== '', fn ($q) => $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], $action).'%'))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();
        $names = User::query()->whereKey($entries->getCollection()->pluck('actor_user_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('Admin/Audit', [
            'entries' => $entries->through(fn (AuditLog $a) => [
                'ulid' => $a->ulid,
                'action' => $a->action,
                'actor_type' => $a->actor_type,
                'actor_user_id' => $a->actor_user_id,
                'actor_name' => $names[$a->actor_user_id] ?? null,
                'subject' => $a->auditable_type ? class_basename($a->auditable_type).' #'.$a->auditable_id : null,
                'changes' => $a->changes,
                'at' => $a->created_at->toDateTimeString(),
            ]),
            'filters' => ['action' => $action],
        ]);
    }
}
