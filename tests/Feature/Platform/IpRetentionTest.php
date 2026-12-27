<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Membership\Models\CertificateVerification;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\Audit;
use Modules\Shared\Support\ClientNetwork;

function purgeIpHashes(): void
{
    test()->artisan('audit:purge-ip-hashes')->assertSuccessful();
    test()->artisan('accounts:purge-ip-hashes')->assertSuccessful();
}

/** @return array{user: User, consent: UserConsent, audit: AuditLog} */
function recordsWithIpHashes(): array
{
    $user = User::factory()->create(['registration_ip_hash' => str_repeat('a', 64)]);
    $consent = UserConsent::record($user->id, 'privacy', true, '2026-12');
    $audit = app(Audit::class)->record('test.action', $user);
    // The console has no request address, so add the hash a web request would have stored.
    DB::table('audit_log_ips')->insertOrIgnore(['audit_log_id' => $audit->id, 'ip_hash' => str_repeat('b', 64), 'created_at' => $audit->created_at]);

    return compact('user', 'consent', 'audit');
}

it('keeps IP hashes until 90 days have passed', function () {
    ['user' => $user, 'consent' => $consent, 'audit' => $audit] = recordsWithIpHashes();

    $this->travel(89)->days();
    purgeIpHashes();

    expect($user->fresh()->registration_ip_hash)->not->toBeNull()
        ->and($consent->fresh()->ip_hash)->not->toBeNull();
    $this->assertDatabaseHas('audit_log_ips', ['audit_log_id' => $audit->id]);
});

it('deletes IP hashes after 90 days and keeps everything else', function () {
    ['user' => $user, 'consent' => $consent, 'audit' => $audit] = recordsWithIpHashes();
    $updatedAt = $user->fresh()->updated_at;

    $this->travel(90)->days();
    purgeIpHashes();

    expect($user->fresh()->registration_ip_hash)->toBeNull()
        ->and($user->fresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and($consent->fresh())
        ->ip_hash->toBeNull()
        ->document_version->toBe('2026-12')
        ->granted->toBeTrue()
        ->and($consent->fresh()->created_at->equalTo($consent->created_at))->toBeTrue()
        ->and($audit->fresh())->not->toBeNull();
    $this->assertDatabaseMissing('audit_log_ips', ['audit_log_id' => $audit->id]);
});

it('runs the deletions every day', function () {
    $commands = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => $event->expression === '0 0 * * *')->map->command->implode("\n");

    expect($commands)->toContain('audit:purge-ip-hashes')->toContain('accounts:purge-ip-hashes')->toContain('membership:purge-lookups');
});

it('promises the same retention period on the privacy page', function () {
    $this->get('/privacy')->assertOk()->assertSee('deleted after '.config('privacy.ip_hash_days').' days');
});

it('stores the address of a web request only as a keyed hash, apart from the audit entry', function () {
    // Tests run in the console; pretend this is a web request.
    (fn () => $this->isRunningInConsole = false)->call(app());
    $audit = app(Audit::class)->record('test.web');
    (fn () => $this->isRunningInConsole = null)->call(app());

    $this->assertDatabaseHas('audit_log_ips', [
        'audit_log_id' => $audit->id,
        'ip_hash' => hash_hmac('sha256', '127.0.0.1', (string) config('app.key')),
    ]);
    expect($audit->fresh()->getAttributes())->not->toHaveKey('ip_hash');
});

it('deletes records of ID checks after 90 days', function () {
    $this->get('/verify/ABCDEFGHJ');
    expect(CertificateVerification::query()->whereNotNull('ip_hash')->count())->toBe(1);

    $this->travel(89)->days();
    $this->artisan('membership:purge-lookups')->assertSuccessful();
    expect(CertificateVerification::query()->count())->toBe(1);

    $this->travel(1)->days();
    $this->artisan('membership:purge-lookups')->assertSuccessful();
    expect(CertificateVerification::query()->count())->toBe(0);
});

it('counts visitors for rate limits without keeping their address', function () {
    $key = ClientNetwork::key('198.51.100.7');
    expect($key)->not->toContain('198.51.100.7')->toHaveLength(64)
        ->and($key)->toBe(ClientNetwork::key('198.51.100.7'))
        ->and($key)->not->toBe(ClientNetwork::key('198.51.100.8'));

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/register', []);
    expect(RateLimiter::attempts('register:'.$key))->toBe(1)
        ->and(RateLimiter::attempts('register:198.51.100.7'))->toBe(0);
});

it('knows every place that stores something made from an address', function () {
    $found = collect(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false))
        ->flatMap(fn (string $table) => collect(Schema::getColumnListing($table))
            ->filter(fn (string $column) => preg_match('/(^|_)ip(_|$)/', $column))
            ->map(fn (string $column) => "{$table}.{$column}"))
        ->sort()->values()->all();

    // A new entry needs a daily deletion and a line on the privacy page.
    // "sessions" stays empty: sessions are kept in Redis, without the address.
    expect($found)->toBe([
        'audit_log_ips.ip_hash', 'certificate_verifications.ip_hash', 'sessions.ip_address',
        'user_consents.ip_hash', 'users.registration_ip_hash',
    ]);
});

it('keeps server logs with addresses for 30 days at most, as the privacy page says', function () {
    $this->get('/privacy')->assertSee('Web server logs are deleted after 30 days');
    expect(file_get_contents(base_path('deploy/host/logrotate-isage-nginx')))->toContain('maxage 30')
        ->and(file_get_contents(base_path('deploy/nginx/nginx.conf')))->toContain('error_log /dev/stderr emerg;')->toContain('access_log off;');
});
