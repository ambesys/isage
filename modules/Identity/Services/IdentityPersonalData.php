<?php

namespace Modules\Identity\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\DataExportRequest;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\SignInAccount;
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
            'name_in_latin_letters' => $user->name_latin,
            'name_changes' => NameChange::query()->where('user_id', $userId)->orderBy('id')->get()->map(fn (NameChange $c) => ['from' => $c->previous_name, 'to' => $c->fullName(), 'latin' => $c->name_latin, 'reason' => $c->reason, 'status' => $c->status, 'note' => $c->note, 'asked_at' => $c->created_at->toIso8601String()])->all(),
            'email' => $user->email,
            'email_changes' => EmailChange::query()->where('user_id', $userId)->orderBy('id')->get()->map(fn (EmailChange $c) => ['from' => $c->old_email, 'to' => $c->new_email, 'status' => $c->status, 'asked_at' => $c->created_at->toIso8601String()])->all(),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'status' => $user->status->value,
            'locale' => $user->getAttribute('locale'),
            'timezone' => $user->getAttribute('timezone'),
            'created_at' => $user->created_at->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
            'sign_in_accounts' => SignInAccount::query()->where('user_id', $userId)->get()->map(fn (SignInAccount $a) => ['company' => $a->provider, 'account_number' => $a->subject, 'connected_at' => $a->created_at->toIso8601String()])->all(),
            'academic_roles' => $user->academicRoles->map(fn ($r) => ['role' => $r->name, 'primary' => $r->id === $primaryId])->all(),
            'preferences' => $user->preferences->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'open_to_expert_requests', 'accepts_connection_requests', 'thank_publicly', 'messaging_policy']),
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

        SignInAccount::query()->where('user_id', $userId)->delete();
        NameChange::query()->where('user_id', $userId)->delete();
        EmailChange::query()->where('user_id', $userId)->delete();
        $user->academicRoles()->detach();
        $user->preferences()->delete();
        $user->syncRoles([]);
        DB::table('sessions')->where('user_id', $userId)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        AccountDeletionRequest::query()->where('user_id', $userId)->update(['reason' => null]);

        // A finished export holds a copy of everything.
        foreach (DataExportRequest::query()->where('user_id', $userId)->get() as $export) {
            if ($export->file_path) {
                Storage::disk('private_documents')->delete($export->file_path);
            }
            $export->delete();
        }

        $user->forceFill([
            'name' => 'Former member',
            'name_latin' => null,
            'email' => 'deleted-'.strtolower($user->ulid).'@deleted.invalid',
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'registration_ip_hash' => null,
            'last_login_at' => null,
            'locale' => config('app.locale'),
            'timezone' => 'UTC',
            'status' => AccountStatus::Anonymized,
            'anonymized_at' => now(),
        ])->save();
    }
}
