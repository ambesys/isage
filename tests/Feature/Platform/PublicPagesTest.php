<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\SupportTicket;
use Modules\Platform\Services\BotProtection;

it('serves every informational page server-rendered with unique titles', function () {
    $titles = [];
    foreach (['/about', '/membership', '/verification-policy', '/privacy', '/terms', '/community-guidelines', '/independent-scholars', '/get-involved', '/leadership', '/conflict-of-interest', '/accessibility', '/contact', '/join', '/join/organization', '/tools', '/tools/h-index', '/tools/citation'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('#<title>(.*?)</title>#', $html, $m);
        $titles[] = $m[1];
    }
    expect(array_unique($titles))->toHaveCount(count($titles));
});

it('labels draft legal texts as pending legal review', function () {
    foreach (['/privacy', '/terms', '/community-guidelines', '/conflict-of-interest'] as $url) {
        $this->get($url)->assertSee('Draft pending legal review');
    }
    $this->get('/about')->assertDontSee('Draft pending legal review');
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

it('rate-limits the contact form', function () {
    $payload = ['name' => 'V', 'email' => 'v@example.org', 'category' => 'general', 'subject' => 'S', 'body' => 'A message that is long enough.'];
    foreach (range(1, 3) as $i) {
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

it('shows the signed-in state in the header', function () {
    $this->actingAs(member())->get('/')->assertSee('id="me-menu"', false)->assertSee('Sign out')->assertDontSee('>Sign in</a>', false);
    auth()->logout();
    $this->get('/')->assertSee('>Sign in</a>', false)->assertDontSee('id="me-menu"', false);
});
