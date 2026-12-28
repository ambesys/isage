<?php

namespace Modules\Platform\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Middleware;
use Modules\Platform\Services\Navigation;
use Modules\Platform\Services\Settings;

/**
 * Inertia middleware for the member area (/app) and admin (/admin) only.
 * Public pages are Blade server-rendered and never pass through here.
 * Shared props contain public settings and the signed-in user's own minimal data.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'inertia';

    public function __construct(private readonly Settings $settings, private readonly Navigation $navigation) {}

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'platform' => fn () => [
                // Nested for ergonomic Vue access: settings.brand.name
                'settings' => Arr::undot($this->settings->public()),
                'assets' => $this->settings->assets(),
            ],
            'announcement' => fn () => $this->settings->announcement(),
            'closedDirectories' => fn () => array_keys(array_filter($this->settings->group('directories'), fn ($open) => ! $open)),
            'nav' => fn () => $this->navigation->for($request),
            'auth' => fn () => $user ? [
                'name' => $user->name,
                'ulid' => $user->ulid,
                'active' => $user->isActive(),
                'pending_deletion' => $user->status->value === 'pending_deletion',
                'staff' => $user->can('admin.access'),
                // Permission names only for staff, used to build the admin menu.
                'permissions' => $user->can('admin.access') ? $user->getAllPermissions()->pluck('name')->merge($user->hasRole('super_admin') ? ['*'] : [])->values() : [],
            ] : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'warning' => $request->session()->get('warning'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
