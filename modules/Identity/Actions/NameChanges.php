<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PersonTitle;
use Modules\Platform\Services\Audit;

/** The only way a member's name changes after sign-up (PRD 4.4). The audit log names the request, not the names in it. */
class NameChanges
{
    public function __construct(private readonly Audit $audit) {}

    public static function pending(User $user): ?NameChange
    {
        return NameChange::query()->where('user_id', $user->id)->where('status', 'pending')->first();
    }

    /** @param array{given_name: string, family_name?: string|null, name_latin?: string|null, reason: string} $data */
    public function request(User $user, array $data): NameChange
    {
        return DB::transaction(function () use ($user, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if (self::pending($user) !== null) {
                throw ValidationException::withMessages(['given_name' => 'You already have a request that is waiting for our check.']);
            }
            $name = PersonTitle::split($data['given_name'], $data['family_name'] ?? null); // the title has its own field
            $change = new NameChange([
                'user_id' => $user->id, 'previous_name' => $user->name, 'previous_name_latin' => $user->name_latin,
                'given_name' => $name['given'], 'family_name' => $name['family'],
                'name_latin' => trim((string) ($data['name_latin'] ?? '')) ?: null, 'reason' => trim($data['reason']), 'status' => 'pending',
            ]);
            if ($change->fullName() === $user->name && $change->name_latin === $user->name_latin) {
                throw ValidationException::withMessages(['given_name' => 'This is already your name here.']);
            }
            $change->save();
            $this->audit->record('user.name_change_requested', $user, ['request' => $change->ulid], $user->id);

            return $change;
        });
    }

    /**
     * Staff correct the name, because the member asked for it or agreed. Stored like an approved request.
     *
     * @param  array{given_name: string, family_name?: string|null, name_latin?: string|null, reason: string}  $data
     */
    public function byStaff(User $user, User $staff, array $data): void
    {
        DB::transaction(function () use ($user, $staff, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($user->is($staff)) {
                throw ValidationException::withMessages(['given_name' => 'Someone else must change your name.']);
            }
            if (self::pending($user) !== null) {
                throw ValidationException::withMessages(['given_name' => 'The member already asked for a change. Decide it under Name changes.']);
            }
            $name = PersonTitle::split($data['given_name'], $data['family_name'] ?? null); // the title has its own field
            $change = new NameChange([
                'user_id' => $user->id, 'previous_name' => $user->name, 'previous_name_latin' => $user->name_latin,
                'given_name' => $name['given'], 'family_name' => $name['family'],
                'name_latin' => trim((string) ($data['name_latin'] ?? '')) ?: null, 'reason' => trim($data['reason']),
                'status' => 'approved', 'decided_by' => $staff->id, 'decided_at' => now(),
            ]);
            if ($change->fullName() === $user->name && $change->name_latin === $user->name_latin) {
                throw ValidationException::withMessages(['given_name' => 'This is already the name here.']);
            }
            $change->save();
            $user->forceFill(['name' => $change->fullName(), 'name_latin' => $change->name_latin])->save();
            $this->audit->record('user.name_changed_by_staff', $user, ['request' => $change->ulid], $staff->id, 'admin');
            NameChangeDecided::dispatch($change->setRelation('user', $user));
        });
    }

    public function withdraw(User $user): void
    {
        DB::transaction(function () use ($user) {
            $change = NameChange::query()->where('user_id', $user->id)->where('status', 'pending')->lockForUpdate()->first();
            if ($change !== null) {
                $change->forceFill(['status' => 'withdrawn', 'decided_at' => now()])->save();
                $this->audit->record('user.name_change_withdrawn', $user, ['request' => $change->ulid], $user->id);
            }
        });
    }

    public function decide(NameChange $change, User $staff, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($change, $staff, $approve, $note) {
            $change = NameChange::query()->lockForUpdate()->findOrFail($change->id);
            if ($change->user_id === $staff->id) {
                throw ValidationException::withMessages(['note' => 'This is your own request. Someone else must decide it.']);
            }
            if ($change->status !== 'pending') {
                throw ValidationException::withMessages(['note' => 'This request was already decided or withdrawn.']);
            }
            $user = User::query()->lockForUpdate()->findOrFail($change->user_id);
            if ($user->status === AccountStatus::Anonymized) {
                throw ValidationException::withMessages(['note' => 'This account was deleted.']);
            }
            $change->forceFill(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $staff->id, 'note' => $note, 'decided_at' => now()])->save();
            if ($approve) {
                $user->forceFill(['name' => $change->fullName(), 'name_latin' => $change->name_latin])->save();
            }
            $this->audit->record($approve ? 'user.name_change_approved' : 'user.name_change_declined', $user, ['request' => $change->ulid], $staff->id);
            NameChangeDecided::dispatch($change->setRelation('user', $user));
        });
    }
}
