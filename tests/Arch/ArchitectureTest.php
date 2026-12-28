<?php

use Symfony\Component\Finder\Finder;

/*
| Module dependency rules — docs/SYSTEM_ARCHITECTURE.md §3.
| Each module may only depend on the modules allowed for it; everything else
| must go through domain events. Add a line whenever a module is created.
*/

arch('php preset: no debugging helpers or legacy functions')->preset()->php();

arch('security preset')->preset()->security()->ignoring('Modules\Platform\Services\ColorContrast');

$modules = ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations', 'Organizations', 'Profiles', 'Moderation', 'Networking', 'Membership', 'Verification', 'Search', 'Leads', 'Admin'];

// module => modules it may use (besides itself)
$allowed = [
    'Shared' => [],
    'Platform' => ['Shared'],
    'Identity' => ['Shared', 'Platform'],
    'Notifications' => ['Shared', 'Platform', 'Identity'],
    'Integrations' => ['Shared', 'Platform', 'Identity', 'Notifications'],
    'Organizations' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations'],
    'Profiles' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations', 'Organizations'],
    'Membership' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Organizations'],
    'Verification' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Organizations', 'Profiles', 'Publications'],
    'Publications' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations', 'Organizations', 'Profiles'],
    'Moderation' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Profiles'],
    'Networking' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations', 'Organizations', 'Profiles', 'Moderation'],
    'Search' => ['Shared', 'Platform', 'Identity', 'Integrations', 'Organizations', 'Profiles', 'Publications', 'Membership'],
    'Leads' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Verification'],
    'Admin' => ['Shared', 'Platform', 'Identity', 'Notifications', 'Integrations', 'Organizations', 'Profiles', 'Publications', 'Moderation', 'Networking', 'Membership', 'Verification', 'Search', 'Leads'],
];

foreach ($allowed as $module => $deps) {
    $forbidden = array_values(array_diff($modules, [$module], $deps));
    if ($forbidden === []) {
        continue;
    }

    arch("{$module} does not depend on ".implode(', ', $forbidden))
        ->expect("Modules\\{$module}")
        ->not->toUse(array_map(fn ($m) => "Modules\\{$m}", $forbidden));
}

// Public data may describe institutions and publications, never create people.
arch('integrations never create members or profiles')
    ->expect('Modules\Integrations')
    ->not->toUse(['Modules\Identity\Actions', 'Modules\Identity\Events', 'Modules\Profiles']);

arch('models extend Eloquent')
    ->expect('Modules\*\Models')
    ->toExtend('Illuminate\Database\Eloquent\Model');

arch('enums are enums')
    ->expect('Modules\*\Enums')
    ->toBeEnums();

arch('controllers never use the DB facade for writes in Admin')
    ->expect('Modules\Admin\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\Schema']);

test('questions use our own popup, not the browser\'s alert', function () {
    $files = Finder::create()->files()->in([base_path('resources'), base_path('modules')])->name(['*.vue', '*.js', '*.blade.php']);
    $found = [];
    foreach ($files as $file) {
        if (preg_match('/(?<![\w.$])(window\.)?(confirm|alert|prompt)\(/', $file->getContents()) === 1) {
            $found[] = $file->getRelativePathname();
        }
    }

    expect($found)->toBe([]);
});
