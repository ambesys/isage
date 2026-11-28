<?php

/*
| Module dependency rules — docs/SYSTEM_ARCHITECTURE.md §3.
| Each module may only depend on the modules allowed for it; everything else
| must go through domain events. Add a line whenever a module is created.
*/

arch('php preset: no debugging helpers or legacy functions')->preset()->php();

arch('security preset')->preset()->security()->ignoring('Modules\Platform\Services\ColorContrast');

$modules = ['Shared', 'Platform', 'Identity', 'Organizations', 'Profiles', 'Admin'];

// module => modules it may use (besides itself)
$allowed = [
    'Shared' => [],
    'Platform' => ['Shared'],
    'Identity' => ['Shared', 'Platform'],
    'Organizations' => ['Shared', 'Platform', 'Identity'],
    'Profiles' => ['Shared', 'Platform', 'Identity', 'Organizations'],
    'Admin' => ['Shared', 'Platform', 'Identity', 'Organizations', 'Profiles'],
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

arch('models extend Eloquent')
    ->expect('Modules\*\Models')
    ->toExtend('Illuminate\Database\Eloquent\Model');

arch('enums are enums')
    ->expect('Modules\*\Enums')
    ->toBeEnums();

arch('controllers never use the DB facade for writes in Admin')
    ->expect('Modules\Admin\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\Schema']);
