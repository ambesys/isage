<?php

use Illuminate\Testing\TestResponse;
use Modules\Platform\Services\Analytics;

function policyOf(TestResponse $page): string
{
    return (string) $page->headers->get('Content-Security-Policy');
}

it('loads nothing from Google and asks once, until the visitor decides', function () {
    $page = $this->get('/')->assertSee('May we count visits?')->assertSee('value="yes" class="btn-secondary"', false)->assertSee('value="no" class="btn-secondary"', false);
    expect($page->getContent())->not->toContain('googletagmanager')->not->toContain('gtm-container')->and(policyOf($page))->not->toContain('google');

    $this->from('/about')->post('/cookie-choice', ['choice' => 'no'])->assertRedirect('/about')->assertCookie(Analytics::COOKIE, 'no');
    $page = $this->withCookie(Analytics::COOKIE, 'no')->get('/')->assertDontSee('May we count visits?')->assertDontSee('gtm-container', false);
    expect(policyOf($page))->not->toContain('google');
    $this->from('/about')->post('/cookie-choice', ['choice' => 'maybe'])->assertSessionHasErrors('choice');
});

it('loads Tag Manager on general pages after a yes, with only the addresses it needs', function () {
    $this->from('/')->post('/cookie-choice', ['choice' => 'yes'])->assertRedirect('/')->assertCookie(Analytics::COOKIE, 'yes');
    $this->withCookie(Analytics::COOKIE, 'yes');
    foreach (['/', '/about', '/privacy', '/join', '/topics', '/universities', '/?utm_source=mail', '/?gtm_debug=1735400000'] as $url) {
        $page = $this->get($url)->assertOk()->assertSee('<meta name="gtm-container" content="GTM-MM2SF994">', false)->assertSee('googletagmanager.com/ns.html?id=GTM-MM2SF994', false)->assertDontSee('May we count visits?');
        expect(policyOf($page))->toContain("script-src 'self' https://www.googletagmanager.com;", 'https://*.google-analytics.com')->not->toContain('unsafe-eval');
    }
});

it('never loads on pages with personal data, codes or forms, or in the member area', function () {
    $user = issuedMember();
    $this->withCookie(Analytics::COOKIE, 'yes');
    foreach ([profileOf($user)->publicUrl(), '/verify', '/verify/'.membershipOf($user)->public_id, '/search?q=ada', '/researchers', '/contact', '/login', '/register', '/forgot-password', '/reset-password/secret?email=a@example.org', '/?code=secret', '/no-such-page'] as $url) {
        $page = $this->get($url)->assertDontSee('googletagmanager', false)->assertDontSee('May we count visits?');
        expect(policyOf($page))->not->toContain('google');
    }
    $this->actingAs($user);
    foreach (['/app', '/app/profile', '/app/settings', profileOf($user)->publicUrl(), '/researchers'] as $url) {
        expect($this->get($url)->assertDontSee('googletagmanager', false)->getContent())->not->toContain('gtm-container');
    }
});

it('counts members on general pages like other visitors, after the same question', function () {
    $user = issuedMember();
    $this->actingAs($user)->get('/about')->assertSee('May we count visits?')->assertDontSee('googletagmanager', false);

    // Only the container's number goes into the page for Google, nothing about the member.
    $this->withCookie(Analytics::COOKIE, 'yes')->get('/about')->assertOk()->assertSee('<meta name="gtm-container" content="GTM-MM2SF994">', false);
    expect(file_get_contents(resource_path('js/analytics.js')))->not->toContain('user_id');
});

it('takes a yes back on the cookie page and deletes the cookies of Google', function () {
    $this->get('/cookies')->assertSee('you have not decided, so they are off');
    $this->withCookie(Analytics::COOKIE, 'yes')->get('/cookies')->assertSee('you accepted them');

    $response = $this->withUnencryptedCookies(['_ga' => 'GA1.1.1.1', '_ga_HL8VPY1HS3' => 'GS2.1', 'other' => 'x'])->post('https://www.example.org/cookie-choice', ['choice' => 'no']);
    $gone = collect($response->headers->getCookies())->filter(fn ($c) => str_starts_with($c->getName(), '_ga'));
    expect($gone->map->getName()->unique()->sort()->values()->all())->toBe(['_ga', '_ga_HL8VPY1HS3'])
        ->and($gone->map->getDomain()->unique()->values()->all())->toBe([null, '.www.example.org', '.example.org'])
        ->and($gone->every(fn ($c) => $c->isCleared()))->toBeTrue()
        ->and(collect($response->headers->getCookies())->map->getName())->not->toContain('other');
});

it('neither asks nor loads without a container, and accepts only container numbers', function () {
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => ['seo.gtm_id' => 'G-HL8VPY1HS3']])->assertSessionHasErrors();
    auth()->logout();
    $this->flushSession();
    settings()->set(['seo.gtm_id' => '']);
    $this->get('/')->assertDontSee('May we count visits?');
    $this->withCookie(Analytics::COOKIE, 'yes')->get('/')->assertDontSee('googletagmanager', false);
});

it('denies everything first and never allows advertising', function () {
    $script = file_get_contents(resource_path('js/analytics.js'));
    expect($script)->toContain("ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied'")
        ->and(substr_count($script, "'granted'"))->toBe(1)
        ->and(strpos($script, "'default'"))->toBeLessThan(strpos($script, "'update'"))
        ->and(strpos($script, "'update'"))->toBeLessThan(strpos($script, 'gtm.js?id='));
});

it('asks first only where consent is needed or the country is unknown', function () {
    foreach (['DE', 'GB', 'CH', 'IN', 'BR', 'CA', 'XX', 'T1', '', 'nonsense'] as $country) {
        $page = $this->withHeader('CF-IPCountry', $country)->get('/')->assertSee('May we count visits?')->assertDontSee('gtm-container', false);
        expect(policyOf($page))->not->toContain('google');
    }
    foreach (['US', 'JP', 'AU'] as $country) {
        $this->withHeader('CF-IPCountry', $country)->get('/')->assertDontSee('May we count visits?')->assertSee('gtm-container', false);
    }
    $this->withHeader('CF-IPCountry', 'US')->get('/cookies')->assertSee('Statistics cookies: on.');
    $this->get('/verify')->assertDontSee('gtm-container', false);
});

it('takes a no and the privacy signal of the browser seriously in every country', function () {
    $this->withHeaders(['CF-IPCountry' => 'US', 'Sec-GPC' => '1']);
    $this->get('/')->assertDontSee('May we count visits?')->assertDontSee('gtm-container', false);
    $this->get('/cookies')->assertSee('your browser asks sites not to track you');
    $this->withHeader('CF-IPCountry', 'DE')->get('/')->assertDontSee('May we count visits?')->assertDontSee('gtm-container', false);
    $this->withCookie(Analytics::COOKIE, 'yes')->get('/')->assertSee('gtm-container', false);

    $this->withHeaders(['CF-IPCountry' => 'US', 'Sec-GPC' => '0']);
    $this->withCookie(Analytics::COOKIE, 'no')->get('/')->assertDontSee('gtm-container', false)->assertDontSee('May we count visits?');

    // Nobody is asked again there, so a no must not end early.
    $kept = $this->from('/')->post('/cookie-choice', ['choice' => 'no'])->getCookie(Analytics::COOKIE);
    expect($kept->getExpiresTime())->toBeGreaterThan(now()->addDays(390)->timestamp);
});

it('keeps the answer small when many Google cookies are removed', function () {
    $cookies = ['_ga' => 'a', '_ga_ABCDEFGHIJ' => 'b', '_ga_KLMNOPQRST' => 'c', '_ga_UVWXYZ1234' => 'd'];
    $response = $this->withUnencryptedCookies($cookies)->post('/cookie-choice', ['choice' => 'no'])->assertRedirect();

    $removed = collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), '_ga'));
    expect($removed->map->getName()->unique()->values()->all())->toEqualCanonicalizing(array_keys($cookies))
        ->and($removed->every(fn ($cookie) => (string) $cookie->getValue() === '' && $cookie->isCleared()))->toBeTrue()
        // The web server accepts 4 KB of headers.
        ->and(strlen((string) $response->headers))->toBeLessThan(3600);
});

it('sends someone who opens the address of the choice to the cookie page', function () {
    $this->get('/cookie-choice')->assertRedirect('/cookies');
});

it('leaves staff out, and their browser also after they sign out', function () {
    $this->withHeader('CF-IPCountry', 'US');
    $this->get('/about')->assertSee('gtm-container', false)->assertCookieMissing(Analytics::STAFF_COOKIE);
    $this->actingAs(issuedMember())->get('/about')->assertSee('gtm-container', false)->assertCookieMissing(Analytics::STAFF_COOKIE);

    $page = $this->actingAs(staff())->get('/about')->assertDontSee('gtm-container', false)->assertDontSee('googletagmanager', false)->assertCookie(Analytics::STAFF_COOKIE, 'yes');
    expect(policyOf($page))->not->toContain('google');

    auth()->logout();
    $this->withCookie(Analytics::STAFF_COOKIE, 'yes')->get('/about')->assertDontSee('gtm-container', false);
    $this->withHeader('CF-IPCountry', 'DE')->get('/about')->assertDontSee('May we count visits?');
});
