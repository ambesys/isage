<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Admin\Services\LaunchReadiness;

beforeEach(function () {
    $this->ready = fn (string $label): bool => collect(app(LaunchReadiness::class)->checks())->keyBy('label')[$label]['ok'];
});

it('lists what is missing and fails until everything is ready', function () {
    $this->artisan('launch:check')->expectsOutputToContain('MISSING  Name the operating entity: Blocks the public launch, not an invite-only soft launch.')->expectsOutputToContain('The owner confirms:')->assertFailed();
    foreach (['Formal name', 'Name the operating entity', 'Governing law', 'Public contact e-mail', 'Conflict of interest page', 'Bot check', 'Virus scanner', 'Journal list', 'Public site'] as $label) {
        expect(($this->ready)($label))->toBeFalse($label);
    }
});

it('notices when each thing is done', function () {
    settings()->set(['brand.formal_name' => 'Society of Tests', 'policy.operator_name' => 'Tests Ltd', 'policy.governing_law' => 'Testland', 'policy.operator_address' => '1 Test Street', 'contact.public_email' => 'hello@example.org', 'policy.founder_businesses' => 'Example Press']);
    staff('super_admin');
    expect(($this->ready)('Second Super Administrator'))->toBeFalse();
    staff('super_admin');

    DB::table('crossref_journals')->insert(['id' => 1, 'title' => 'Journal of Tests']);

    foreach (['Formal name', 'Name the operating entity', 'Governing law', 'Public contact e-mail', 'Second Super Administrator', 'Conflict of interest page', 'Journal list', 'No test accounts'] as $label) {
        expect(($this->ready)($label))->toBeTrue($label);
    }
    member(['is_demo' => true]);
    expect(($this->ready)('No test accounts'))->toBeFalse();
});

it('does not accept the public Turnstile test keys', function () {
    settings()->set(['features.turnstile' => true]);
    config(['services.turnstile' => ['site_key' => '1x00000000000000000000AA', 'secret' => '1x0000000000000000000000000000000AA']]);
    expect(($this->ready)('Bot check'))->toBeFalse();
    config(['services.turnstile' => ['site_key' => '0x4AAAreal', 'secret' => '0x4AAAsecret']]);
    expect(($this->ready)('Bot check'))->toBeTrue();
});

it('shows the list to staff with settings access until search engines are let in', function () {
    $this->actingAs(staff('content_moderator'))->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('launch', null));
    $this->actingAs(staff('super_admin'))->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->has('launch.checks', 13)->has('launch.owner')->has('launch.after')->has('launch.switches', 2));
    settings()->set(['seo.allow_indexing' => true]);
    $this->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('launch', null));
});
