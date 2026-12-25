<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\Audit;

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

it('runs both deletions every day', function () {
    $commands = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => $event->expression === '0 0 * * *')->map->command->implode("\n");

    expect($commands)->toContain('audit:purge-ip-hashes')->toContain('accounts:purge-ip-hashes');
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
