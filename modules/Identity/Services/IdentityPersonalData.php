<?php

namespace Modules\Identity\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Shared\Contracts\PersonalDataContributor;

/**
 * The account itself. Anonymised last, after every other module.
 */
class IdentityPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'account';
    }

    public function export(int $userId): array
    {
        $user = User::query()->with(['academicRoles', 'preferences'])->findOrFail($userId);
        $primaryId = $user->primaryRole()?->id;

        return [
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'status' => $user->status->value,
            'locale' => $user->getAttribute('locale'),
            'timezone' => $user->getAttribute('timezone'),
            'created_at' => $user->created_at->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
            'academic_roles' => $user->academicRoles->map(fn ($r) => ['role' => $r->name, 'primary' => $r->id === $primaryId])->all(),
            'preferences' => $user->preferences->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'open_to_expert_requests', 'accepts_connection_requests', 'messaging_policy']),
            'consents' => UserConsent::query()->where('user_id', $userId)->orderBy('id')->get(['consent_type', 'document_version', 'granted', 'created_at'])->toArray(),
        ];
    }

    public function files(int $userId): array
    {
        return [];
    }

    /** Keeps the row (memberships and audit trails reference it) but removes everything identifying. */
    public function anonymise(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $user->academicRoles()->detach();
        $user->preferences()->delete();
        $user->syncRoles([]);
        DB::table('sessions')->where('user_id', $userId)->delete();

        $user->forceFill([
            'name' => 'Former member',
            'email' => 'deleted-'.strtolower($user->ulid).'@deleted.invalid',
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'registration_ip_hash' => null,
            'status' => AccountStatus::Anonymized,
            'anonymized_at' => now(),
        ])->save();
    }
}
