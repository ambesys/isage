<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Verification\Models\VerificationClaim;

beforeEach(fn () => Storage::fake('private_documents'));

it('refuses production and any unknown environment', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    expect(Artisan::call('staging:test-data'))->toBe(1)
        ->and(User::query()->count())->toBe(0)
        ->and(Organization::query()->count())->toBe(0);
})->with(['production', 'prod', '']);

it('marks every member and organization as test data, without staff', function () {
    $this->artisan('staging:test-data')->assertSuccessful();

    $users = User::query()->get();
    expect($users)->toHaveCount(8)
        ->and($users->every(fn (User $u) => $u->is_demo && str_contains($u->name, '(Test)') && str_ends_with($u->email, '@example.test')))->toBeTrue()
        ->and($users->contains(fn (User $u) => $u->isStaff()))->toBeFalse()
        ->and(IndividualProfile::query()->where('is_demo', false)->count())->toBe(0)
        ->and(IndividualProfile::query()->where('display_name', 'not like', '%(Test)%')->count())->toBe(0);

    $organizations = Organization::query()->get();
    expect($organizations)->toHaveCount(3)
        ->and($organizations->every(fn (Organization $o) => $o->is_demo && str_starts_with($o->official_name, 'Test ')))->toBeTrue()
        ->and(Membership::query()->where('status', 'active')->count())->toBe(9) // 7 members + 2 organizations
        ->and(VerificationClaim::query()->where('status', 'approved')->count())->toBe(1);
});

it('adds nothing twice and replaces the password', function () {
    Artisan::call('staging:test-data');
    preg_match('/all of them: (\S+)/', Artisan::output(), $first);
    $counts = fn () => [User::query()->count(), Organization::query()->count(), Membership::query()->count(), VerificationClaim::query()->count()];
    $before = $counts();

    Artisan::call('staging:test-data');
    preg_match('/all of them: (\S+)/', Artisan::output(), $second);

    $hash = User::query()->where('email', 'maya@example.test')->firstOrFail()->password;
    expect($counts())->toBe($before)
        ->and($second[1])->not->toBe($first[1])
        ->and(Hash::check($second[1], $hash))->toBeTrue()
        ->and(Hash::check($first[1], $hash))->toBeFalse();
});

it('never takes over an ordinary account', function () {
    $real = member(['email' => 'maya@example.test']);

    expect(Artisan::call('staging:test-data'))->toBe(1)
        ->and($real->fresh()->password)->toBe($real->password)
        ->and(User::query()->count())->toBe(1);
});

it('is not part of a deploy or the ordinary seeder', function () {
    $files = [...glob(base_path('deploy/host/*')), ...glob(base_path('.github/workflows/*')), base_path('database/seeders/DatabaseSeeder.php'), base_path('composer.json')];

    foreach (array_filter($files, 'is_file') as $file) {
        expect(file_get_contents($file))->not->toContain('staging:test-data')->not->toContain('SeedTestData');
    }
});
