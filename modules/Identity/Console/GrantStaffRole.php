<?php

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Modules\Identity\Database\Seeders\StaffRolesSeeder;
use Modules\Identity\Models\User;
use Modules\Platform\Services\Audit;

/**
 * Bootstrap or manage staff from the server shell (e.g. the first Super Administrator).
 * Usage: php artisan staff:grant someone@example.org super_admin
 */
class GrantStaffRole extends Command
{
    protected $signature = 'staff:grant {email} {role} {--revoke : Remove the role instead}';

    protected $description = 'Grant or revoke a platform staff role for an existing, verified member';

    public function handle(Audit $audit): int
    {
        $role = (string) $this->argument('role');
        if (! array_key_exists($role, StaffRolesSeeder::ROLES)) {
            $this->error('Unknown role. Valid roles: '.implode(', ', array_keys(StaffRolesSeeder::ROLES)));

            return self::FAILURE;
        }

        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();
        if (! $user) {
            $this->error('No account with that e-mail. The person must register first.');

            return self::FAILURE;
        }

        if (! $user->hasVerifiedEmail()) {
            $this->error('The account e-mail is not verified yet.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $user->removeRole($role);
            $audit->record('staff.role_revoked', $user, ['role' => $role], null, 'system');
            $this->info("Revoked {$role}.");
        } else {
            $user->assignRole($role);
            $audit->record('staff.role_granted', $user, ['role' => $role], null, 'system');
            $this->info("Granted {$role}. The user must enable two-factor authentication before accessing /admin.");
        }

        return self::SUCCESS;
    }
}
