<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Platform\Models\SupportTicket;
use Modules\Platform\Pages\PageCatalog;
use Modules\Platform\Services\BotProtection;

it('serves every informational page server-rendered with unique titles', function () {
    $titles = [];
    foreach (['/about', '/membership', '/verification-policy', '/privacy', '/terms', '/cookies', '/community-guidelines', '/reports-and-takedowns', '/independent-scholars', '/get-involved', '/leadership', '/conflict-of-interest', '/accessibility', '/contact', '/join', '/join/organization', '/tools', '/tools/h-index', '/tools/citation'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('#<title>(.*?)</title>#', $html, $m);
        $titles[] = $m[1];
    }
    expect(array_unique($titles))->toHaveCount(count($titles));
});

it('shows the version and date on every policy', function () {
    foreach (['/privacy', '/terms', '/cookies', '/community-guidelines', '/verification-policy', '/reports-and-takedowns', '/accessibility', '/conflict-of-interest'] as $url) {
        $version = ['/privacy' => '2.5', '/cookies' => '1.5', '/terms' => '1.3', '/verification-policy' => '1.1', '/community-guidelines' => '1.1', '/reports-and-takedowns' => '1.1', '/conflict-of-interest' => '1.2'][$url] ?? '1.0';
        $day = ['/privacy' => '2 January 2027', '/cookies' => '2 January 2027', '/conflict-of-interest' => '30 December 2026', '/terms' => '31 December 2026', '/verification-policy' => '31 December 2026', '/community-guidelines' => '31 December 2026', '/reports-and-takedowns' => '31 December 2026'][$url] ?? '28 December 2026';
        $this->get($url)->assertSee("Version {$version}, {$day}")->assertDontSee('Draft pending legal review');
    }
    $this->get('/about')->assertDontSee('Draft pending legal review')->assertDontSee('Version ');
});

it('gets a new version number whenever a built-in policy text changes', function () {
    // Consents are stored with the version. Changed a text? Raise its version and date in PageCatalog, then update this list.
    $texts = [];
    foreach (PageCatalog::PAGES as $slug => $page) {
        if (isset($page['version'])) {
            $texts[$slug] = $page['version'][0].' '.substr(hash_file('sha256', base_path("modules/Platform/resources/pages/{$slug}.md")), 0, 12);
        }
    }
    expect($texts)->toBe([
        'verification-policy' => '1.1 f35f44c64b8a',
        'conflict-of-interest' => '1.2 cbf5ecbcf898',
        'accessibility' => '1.0 b57fe4d54c39',
        'privacy' => '2.5 7e4a48dd96af',
        'terms' => '1.3 148d0818bfec',
        'cookies' => '1.5 d82954727a2a',
        'community-guidelines' => '1.1 069b79f513f5',
        'reports-and-takedowns' => '1.1 8dbeac6f7eee',
    ]);
});

it('names the legal entity in the privacy policy and the terms, or says that it is not named yet', function () {
    foreach (['/privacy', '/terms'] as $url) {
        $this->get($url)->assertSee('is not named here yet');
    }
    settings()->set(['policy.operator_name' => 'Society of <b>Tests</b>', 'policy.operator_address' => '1 Test Street, Testville']);
    foreach (['/privacy', '/terms'] as $url) {
        $this->get($url)->assertSee('is operated by Society of <b>Tests</b>, 1 Test Street, Testville, which is responsible for your data')->assertDontSee('is not named here yet');
    }
});

it('shows the governing law in the terms, or that it is to be confirmed', function () {
    $this->get('/terms')->assertSee('Governing law and jurisdiction: to be confirmed.');
    settings()->set(['policy.governing_law' => 'Testland']);
    $this->get('/terms')->assertSee('Governing law and jurisdiction: Testland.')->assertDontSee('to be confirmed');
});

it('lists every cookie that the site sets', function () {
    $page = $this->get('/cookies')->getContent();
    $member = member();
    $this->post('/logout');
    $response = $this->post('/login', ['email' => $member->email, 'password' => 'password', 'remember' => '1']);
    $names = collect($response->headers->getCookies())->map(fn ($c) => preg_replace(['/^.*-session$/', '/^remember_web.*/'], ['-session', 'remember_web'], $c->getName()))->unique();
    expect($names)->toContain('-session', 'remember_web', 'XSRF-TOKEN');
    foreach ($names as $name) {
        expect($page)->toContain($name);
    }
});

it('takes a copyright notice through the contact form', function () {
    $this->get('/contact?topic=copyright')->assertSee('<option value="copyright" selected', false);
});

it('states that membership is not a qualification', function () {
    $this->get('/membership')->assertSee('does not independently certify academic qualifications', false);
});

it('stores contact messages with the e-mail encrypted at rest', function () {
    $this->post('/contact', [
        'name' => 'Visitor', 'email' => 'visitor@example.org', 'category' => 'general',
        'subject' => 'Question', 'body' => 'I would like to know more about membership.',
    ])->assertRedirect('/contact');

    expect(SupportTicket::query()->first()->email)->toBe('visitor@example.org')
        ->and(DB::table('support_tickets')->value('email'))->not->toContain('visitor@example.org');
});

it('drops contact messages from bots without telling them', function () {
    $this->post('/contact', [
        'name' => 'Bot', 'email' => 'bot@example.org', 'category' => 'general', 'subject' => 'Buy', 'body' => 'Cheap backlinks for your site, click here now.',
        BotProtection::HONEYPOT_FIELD => 'http://spam.example',
    ])->assertRedirect('/contact')->assertSessionHas('success');

    expect(SupportTicket::query()->count())->toBe(0);
});

it('tells a person who missed the check that nothing was sent, and keeps the text', function () {
    config(['services.turnstile' => ['site_key' => 'site', 'secret' => 'secret']]);
    settings()->set(['features.turnstile' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
    $message = ['name' => 'Ada', 'email' => 'ada@example.org', 'category' => 'general', 'subject' => 'A question', 'body' => 'I would like to know more about membership.'];

    $this->post('/contact', $message)->assertRedirect(url('/contact').'#bot-check');
    expect(SupportTicket::query()->count())->toBe(0);
    $this->get('/contact')->assertSee(BotProtection::message())->assertSee('I would like to know more about membership.')->assertSee('A question')->assertDontSee('has been received');

    $this->post('/contact', $message + [BotProtection::ANSWER_FIELD => 'token'])->assertSessionHas('success');
    expect(SupportTicket::query()->count())->toBe(1);
});

it('rate-limits the contact form', function () {
    $payload = ['name' => 'V', 'email' => 'v@example.org', 'category' => 'general', 'subject' => 'S', 'body' => 'A message that is long enough.'];
    foreach (range(1, 6) as $i) {
        $this->post('/contact', $payload);
    }
    $this->post('/contact', $payload)->assertStatus(429);
});

it('hides homepage statistics until real counts reach the threshold', function () {
    member();
    $this->get('/')->assertDontSee('Platform statistics');

    settings()->set(['home.stats_threshold' => 1]);
    Cache::forget('home.stats');
    $this->get('/')->assertSee('Platform statistics')->assertSee('Members');
});

it('lights up only countries of public profiles on the home page globe', function () {
    $this->get('/')->assertDontSee('data-globe', false)->assertSee('images/home/globe.svg');

    $row = fn (int $id, string $type, string $audience, ?string $country) => DB::table('search_documents')->insert([
        'entity_type' => $type, 'entity_id' => $id, 'audience' => $audience, 'country_code' => $country,
        'title' => 'Test', 'body' => 'Test', 'indexed_at' => now(),
    ]);
    $row(1, 'person', 'public', 'IN');
    $row(2, 'person', 'public', 'IN');
    $row(3, 'person', 'members', 'BR');
    $row(4, 'organization', 'public', 'FR');
    $row(5, 'person', 'public', null);
    Cache::forget('home.countries');

    $this->get('/')->assertSee('data-countries="IN"', false)->assertSee(': India')->assertDontSee('Brazil')->assertDontSee(': France');
});

it('shows the signed-in state in the header', function () {
    $this->actingAs(member())->get('/')->assertSee('id="me-menu"', false)->assertSee('Sign out')->assertDontSee('>Sign in</a>', false);
    auth()->logout();
    $this->get('/')->assertSee('>Sign in</a>', false)->assertDontSee('id="me-menu"', false);
});
