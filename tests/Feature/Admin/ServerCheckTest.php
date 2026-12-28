<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Admin\Services\ServerHealth;
use Modules\Notifications\Notifications\PlatformNotice;

function fakeDisk(int $usedPercent): void
{
    app()->bind(ServerHealth::class, fn () => new class($usedPercent) extends ServerHealth
    {
        public function __construct(private int $used) {}

        protected function space(string $path): array
        {
            return [100e9, (100 - $this->used) * 1e9];
        }
    });
}

beforeEach(function () {
    $this->status = sys_get_temp_dir().'/backup-status-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->status);
    config(['platform.server.disks' => ['Site disk' => '/x'], 'platform.server.volume_from_percent' => [], 'platform.server.backup_status_path' => $this->status, 'platform.server.backups_expected' => false]);
    fakeDisk(50);
});
afterEach(fn () => File::deleteDirectory($this->status));

test('staff who look after the server are told about a full disk, once a day', function () {
    Notification::fake();
    $owner = staff('super_admin');
    $admin = staff('platform_admin');
    $moderator = staff('content_moderator');

    fakeDisk(79);
    $this->artisan('server:check')->assertSuccessful();
    Notification::assertNothingSent();

    fakeDisk(80);
    $this->artisan('server:check')->assertSuccessful();
    $this->artisan('server:check')->assertSuccessful();
    foreach ([$owner, $admin] as $user) {
        Notification::assertSentToTimes($user, PlatformNotice::class, 1);
        Notification::assertSentTo($user, fn (PlatformNotice $n) => $n->type() === 'server_alert' && str_contains($n->lines()[0], '80% used, 20.0 GB free'));
    }
    Notification::assertNotSentTo($moderator, PlatformNotice::class);

    $this->travel(25)->hours();
    $this->artisan('server:check')->assertSuccessful();
    Notification::assertSentToTimes($owner, PlatformNotice::class, 2);
});

test('a problem that was solved and comes back is sent again', function () {
    Notification::fake();
    $owner = staff('super_admin');
    foreach ([90, 60, 90] as $used) {
        fakeDisk($used);
        $this->artisan('server:check')->assertSuccessful();
    }
    Notification::assertSentToTimes($owner, PlatformNotice::class, 2);
});

test('backups are checked only when they are expected', function () {
    $state = fn () => collect(app(ServerHealth::class)->checks())->pluck('ok', 'key');
    expect($state()['backups'])->toBeTrue();

    config(['platform.server.backups_expected' => true]);
    expect($state()['backup:database'])->toBeFalse()->and($state()['backup:files'])->toBeFalse();

    foreach (['database', 'files'] as $kind) {
        File::put("{$this->status}/{$kind}", now()->utc()->format('Y-m-d\TH:i:s\Z')."\n");
    }
    expect($state()['backup:database'])->toBeTrue()->and($state()['backup:files'])->toBeTrue();

    // Backups run once a night.
    $this->travel(25)->hours();
    expect($state()['backup:database'])->toBeTrue()->and($state()['backup:files'])->toBeTrue();
    $this->travel(2)->hours();
    expect($state()['backup:database'])->toBeFalse()->and($state()['backup:files'])->toBeFalse();

    File::put("{$this->status}/database", 'not a time');
    expect($state()['backup:database'])->toBeFalse();
});

test('jobs that failed in the last day are a problem', function () {
    $add = fn ($at) => DB::table('failed_jobs')->insert(['uuid' => fake()->uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $at]);
    $check = fn () => collect(app(ServerHealth::class)->checks())->firstWhere('key', 'failed_jobs');
    $add(now()->subDays(2));
    expect($check()['ok'])->toBeTrue();
    $add(now()->subHour());
    expect($check())->toMatchArray(['ok' => false, 'value' => '1']);
});

test('the dashboard shows the server only to staff who may see it', function () {
    $this->actingAs(staff('platform_admin'))->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('server.0.value', '50% used, 50.0 GB free')->where('server.0.ok', true));
    $this->actingAs(staff('content_moderator'))->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('server', null));
});

test('the real disk of this computer can be read', function () {
    app()->bind(ServerHealth::class, fn () => new ServerHealth);
    config(['platform.server.disks' => ['Site disk' => storage_path(), 'Missing' => '/no/such/place']]);
    $checks = collect(app(ServerHealth::class)->checks())->keyBy('key');
    expect($checks['disk:Site disk']['value'])->toMatch('/^\d+% used, [\d,.]+ GB free$/')->and($checks['disk:Missing']['ok'])->toBeFalse();
});

test('it says when the planned extra disk is needed', function (int $site, int $server, bool $ok, string $value) {
    config(['platform.server.disks' => ['Site disk' => '/site', 'Server disk' => '/'], 'platform.server.volume_from_percent' => ['Site disk' => 70, 'Server disk' => 85]]);
    app()->bind(ServerHealth::class, fn () => new class($site, $server) extends ServerHealth
    {
        public function __construct(private int $site, private int $server) {}

        protected function space(string $path): array
        {
            return [100e9, (100 - ($path === '/' ? $this->server : $this->site)) * 1e9];
        }
    });
    $check = collect(app(ServerHealth::class)->checks())->firstWhere('key', 'disk:volume');
    expect($check['ok'])->toBe($ok)->and($check['value'])->toBe($value);
})->with([
    'enough room' => [69, 84, true, 'Not needed yet'],
    'site full' => [70, 50, false, 'Needed: Site disk 70%'],
    'server full' => [20, 85, false, 'Needed: Server disk 85%'],
    'both' => [75, 90, false, 'Needed: Site disk 75%, Server disk 90%'],
]);

it('shows the last reading of the scheduled check when the website may not measure a disk', function () {
    config(['platform.server.disks' => ['Server disk' => '/'], 'platform.server.volume_from_percent' => []]);
    $website = fn () => collect((new class extends ServerHealth
    {
        protected function measure(string $path): array
        {
            return [0.0, 0.0];
        }
    })->checks())->firstWhere('key', 'disk:Server disk');

    expect($website())->toMatchArray(['value' => 'Not readable', 'ok' => false]);

    app()->bind(ServerHealth::class, fn () => new class extends ServerHealth
    {
        protected function measure(string $path): array
        {
            return [100e9, 60e9];
        }
    });
    $this->artisan('server:check');

    expect($website())->toMatchArray(['value' => '40% used, 60.0 GB free', 'ok' => true]);

    // The scheduler stopped: an old reading must not look current.
    $this->travel(61)->minutes();
    expect($website()['value'])->toBe('Not readable');
});
