<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Database\Seeders\AcademicRolesSeeder;
use Modules\Identity\Database\Seeders\StaffRolesSeeder;
use Modules\Organizations\Database\Seeders\OrganizationTypesSeeder;
use Modules\Platform\Database\Seeders\PlatformSettingsSeeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Essential system configuration and reference data only. Idempotent and
     * safe in every environment. No demonstration records are created here.
     */
    public function run(): void
    {
        $this->call([
            PlatformSettingsSeeder::class,
            AcademicRolesSeeder::class,
            StaffRolesSeeder::class,
            OrganizationTypesSeeder::class,
        ]);
    }
}
