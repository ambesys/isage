<?php

use Illuminate\Support\Facades\Http;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\BotProtection;
use Modules\Search\Sitemaps\SitemapSources;

beforeEach(function () {
    $this->save = fn (array $values, string $role = 'super_admin') => $this->actingAs(staff($role))->put('/admin/settings', ['values' => $values]);
});

it('shows an announcement to visitors and members between its dates', function () {
    $this->travelTo('2027-03-10 12:00:00');
    ($this->save)([
        'announcement.text' => 'Maintenance <b>on Sunday</b>', 'announcement.link_url' => 'https://example.org/news', 'announcement.link_text' => '',
        'announcement.starts_on' => '2027-03-11', 'announcement.ends_on' => '2027-03-12',
    ])->assertSessionHasNoErrors();
    $member = member();
    $shown = function () use ($member): bool {
        auth()->logout();
        $public = str_contains($this->get('/about')->assertOk()->getContent(), 'Maintenance &lt;b&gt;on Sunday');
        $this->actingAs($member)->get('/app')->assertInertia(fn ($page) => $public ? $page->where('announcement.text', 'Maintenance <b>on Sunday</b>') : $page->where('announcement', null));

        return $public;
    };

    expect($shown())->toBeFalse();
    $this->travelTo('2027-03-11 00:00:01');
    expect($shown())->toBeTrue();
    $this->get('/about')->assertSee('href="https://example.org/news"', false)->assertSee('Read more');
    $this->travelTo('2027-03-12 23:59:59');
    expect($shown())->toBeTrue();
    $this->travelTo('2027-03-13 00:00:01');
    expect($shown())->toBeFalse();
});

it('refuses wrong dates and unsafe links', function (array $values, string $field) {
    ($this->save)($values)->assertSessionHasErrors($field);
})->with([
    'not a date' => [['announcement.starts_on' => '2027-02-30'], 'announcement.starts_on'],
    'ends before it starts' => [['announcement.starts_on' => '2027-03-12', 'announcement.ends_on' => '2027-03-11'], 'announcement.ends_on'],
    'script link' => [['announcement.link_url' => 'javascript:alert(1)'], 'announcement.link_url'],
]);

it('compares a new last day with the saved first day', function () {
    ($this->save)(['announcement.starts_on' => '2027-03-12'])->assertSessionHasNoErrors();
    ($this->save)(['announcement.ends_on' => '2027-03-11'])->assertSessionHasErrors('announcement.ends_on');
    ($this->save)(['announcement.starts_on' => '', 'announcement.ends_on' => '2027-03-11'])->assertSessionHasNoErrors();
});

it('closes a list everywhere and leaves the rest open', function (string $list) {
    $page = '/'.$list;
    $reader = fn () => $this->actingAs(member());
    $reader()->get($page)->assertOk();

    settings()->set(['directories.'.$list => false]);

    $reader()->get($page)->assertNotFound();
    auth()->logout();
    // Only members can open the expert finder, so visitors are asked to sign in first.
    $list === 'experts' ? $this->get($page)->assertRedirect() : $this->get($page)->assertNotFound();
    expect(page_exists($page))->toBeFalse();
    foreach (['/', '/about', '/privacy', '/membership'] as $public) {
        $this->get($public)->assertOk()->assertDontSee('href="'.url($page).'"', false);
    }
    expect(collect(app(SitemapSources::class)->all()['pages']())->pluck(0))->not->toContain(url($page));
})->with(['researchers', 'educators', 'experts', 'organizations', 'universities', 'colleges', 'research-organizations', 'journals', 'publishers', 'publications', 'topics', 'collaborations']);

it('has a switch for every list, and only for lists that exist', function () {
    $lists = collect(app('router')->getRoutes())->filter(fn ($route) => in_array('directory.open', $route->gatherMiddleware(), true))
        ->map(fn ($route) => strtok($route->uri(), '/'))->unique()->sort()->values()->all();

    expect(collect(settings()->group('directories'))->keys()->sort()->values()->all())->toBe($lists);
});

it('keeps profiles and search open when the people lists are closed', function () {
    $user = member();
    profileOf($user)->update(['visibility' => 'public']);
    settings()->set(['directories.researchers' => false, 'directories.educators' => false]);

    $this->get(profileOf($user)->publicUrl())->assertOk();
    $this->get('/search')->assertOk();
    $this->actingAs($user)->get('/app')->assertInertia(fn ($page) => $page->where('closedDirectories', ['researchers', 'educators']));
});

it('switches a service on only when its keys are there', function () {
    config(['services.turnstile' => ['site_key' => null, 'secret' => null]]);
    settings()->set(['features.turnstile' => false]);
    ($this->save)(['features.turnstile' => true])->assertSessionHasErrors('features.turnstile');
    ($this->save)(['features.orcid' => true])->assertSessionHasErrors('features.orcid');
    expect(app(OrcidClient::class)->isEnabled())->toBeFalse();

    config(['services.turnstile' => ['site_key' => 'site', 'secret' => 'secret'], 'integrations.orcid' => ['environment' => 'sandbox', 'client_id' => 'APP', 'client_secret' => 'x', 'terms_reviewed_on' => '2027-01-01']]);
    ($this->save)(['features.turnstile' => true, 'features.orcid' => true])->assertSessionHasNoErrors();
    expect(app(BotProtection::class)->enabled())->toBeTrue()->and(app(OrcidClient::class)->isEnabled())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'settings.updated')->latest('id')->first()->actor_user_id)->not->toBeNull();
});

it('still saves the other settings while Turnstile waits for its keys', function () {
    config(['services.turnstile' => ['site_key' => null, 'secret' => null]]);
    ($this->save)(['features.turnstile' => true, 'policy.min_age' => 18])->assertSessionHasNoErrors();
    expect(settings('policy.min_age'))->toBe(18)->and(app(BotProtection::class)->enabled())->toBeFalse();
});

it('keeps the hidden form field check when Turnstile is off', function () {
    Http::fake();
    config(['services.turnstile' => ['site_key' => 'site', 'secret' => 'secret']]);
    settings()->set(['features.turnstile' => false]);

    expect(app(BotProtection::class)->passes(request()->merge([BotProtection::HONEYPOT_FIELD => 'x'])))->toBeFalse()
        ->and(app(BotProtection::class)->passes(request()->replace([])))->toBeTrue();
    Http::assertNothingSent();
});

it('shows the formal name only when it is set', function () {
    $this->get('/about')->assertDontSee('formal name');
    settings()->set(['brand.formal_name' => 'International Society of <Testing>']);
    foreach (['/about', '/terms', '/privacy'] as $page) {
        $this->get($page)->assertSee('The formal name of')->assertSee('International Society of &lt;Testing&gt;', false);
    }
    $this->get('/verify')->assertSee('International Society of');
});

it('tells staff which keys are set, and nothing more', function () {
    config(['services.turnstile' => ['site_key' => 'public-site-key', 'secret' => 'hidden-turnstile-secret'], 'integrations.openalex.key' => null, 'integrations.orcid.client_id' => 'only-the-id', 'integrations.orcid.client_secret' => null]);

    $this->actingAs(staff('super_admin'))->get('/admin/settings')->assertOk()
        ->assertInertia(fn ($page) => $page->where('secrets.Cloudflare Turnstile keys', true)->where('secrets.OpenAlex key', false)->where('secrets.ORCID keys', false))
        ->assertDontSee('hidden-turnstile-secret')->assertDontSee('only-the-id')->assertDontSee((string) config('app.key'));
});
