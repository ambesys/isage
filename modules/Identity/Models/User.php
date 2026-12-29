<?php

namespace Modules\Identity\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Notifications\ResetPasswordLink;
use Modules\Shared\Concerns\HasPublicUlid;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $name_latin
 * @property string $email
 * @property bool $has_password
 * @property Carbon|null $email_verified_at
 * @property AccountStatus $status
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $last_login_at
 * @property Carbon $created_at
 */
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicUlid, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'password', 'status', 'locale', 'timezone', 'adult_attested_at', 'registration_ip_hash', 'is_demo'];

    protected $attributes = ['has_password' => true];

    protected $hidden = ['password', 'has_password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'email', 'registration_ip_hash'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'adult_attested_at' => 'datetime',
            'last_login_at' => 'datetime',
            'suspended_until' => 'datetime',
            'password' => 'hashed',
            'has_password' => 'boolean',
            'status' => AccountStatus::class,
            'is_demo' => 'boolean',
        ];
    }

    /** @return BelongsToMany<AcademicRole, $this> */
    public function academicRoles(): BelongsToMany
    {
        return $this->belongsToMany(AcademicRole::class, 'user_academic_roles')
            ->withPivot('is_primary')
            ->withTimestamps()
            ->orderBy('sort_order');
    }

    /** @return HasOne<UserPreference, $this> */
    public function preferences(): HasOne
    {
        return $this->hasOne(UserPreference::class)->withDefault();
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    public function isStaff(): bool
    {
        return $this->can('admin.access');
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function primaryRole(): ?AcademicRole
    {
        return $this->academicRoles->firstWhere('pivot.is_primary', true) ?? $this->academicRoles->first();
    }
}
