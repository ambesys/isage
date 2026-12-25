<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\RoleGroup;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property RoleGroup $role_group
 */
class AcademicRole extends Model
{
    protected $fillable = ['code', 'name', 'role_group', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['role_group' => RoleGroup::class, 'is_active' => 'boolean'];
    }

    /** @param Builder<AcademicRole> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * Roles grouped for forms.
     *
     * @return array<int, array{group: string, label: string, roles: array<int, array{code: string, name: string}>}>
     */
    public static function groupedOptions(): array
    {
        return static::query()->active()->get()
            ->groupBy(fn (self $role) => $role->role_group->value)
            ->map(fn ($roles, $group) => [
                'group' => $group,
                'label' => RoleGroup::from($group)->label(),
                'roles' => $roles->map(fn (self $r) => ['code' => $r->code, 'name' => $r->name])->values()->all(),
            ])->values()->all();
    }
}
