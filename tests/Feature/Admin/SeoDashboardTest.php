<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Models\MissingPage;
use Modules\Platform\Models\Redirect;
use Modules\Platform\Services\Settings;
use Modules\Platform\Services\Slugs;
use Modules\Search\Seo\PageCheck;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->seo = staff('seo_manager');
    $this->follow = fn (string $path, string $from = '', string $agent = 'Mozilla/5.0') => $this->get($path, array_filter(['Referer' => $from, 'User-Agent' => $agent]));
    $this->add = fn (string $from, string $to) => $this->actingAs($this->seo)->from('/admin/seo')->post('/admin/seo/redirects', ['from' => $from, 'to' => $to]);
});

it('is only for staff who manage search engines', function () {
    $this->actingAs(member())->get('/admin/seo')->assertNotFound();
    $this->actingAs(staff('verification_officer'))->get('/admin/seo')->assertForbidden();
    $this->post('/admin/seo/redirects', ['from' => '/a', 'to' => '/journals'])->assertForbidden();
    $this->actingAs($this->seo)->get('/admin/seo')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Seo')
        ->where('status.open', false)->where('sitemap.built', null)->where('sitemap.late', false)->where('check', null)->where('can.run', true));
});

it('notes an address only when something links to it, without visitor data', function () {
    ($this->follow)('/old-page')->assertNotFound();
    ($this->follow)('/wp-login.php')->assertNotFound();
    expect(MissingPage::query()->count())->toBe(0);

    ($this->follow)('/old-page?token=secret', 'http://localhost/about?x=1')->assertNotFound();
    ($this->follow)('/old-page', 'https://elsewhere.example/private/list');
    ($this->follow)('/old-page', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1)');
    $page = MissingPage::query()->sole();
    expect([$page->path, $page->linked_on, $page->from_own_pages, $page->from_other_sites, $page->from_search_engines])->toEqual(['/old-page', '/about', 1, 1, 1])
        ->and(json_encode($page->getAttributes()))->not->toContain('elsewhere')->not->toContain('secret')->not->toContain('127.0.0.1')
        ->and(Schema::getColumnListing('missing_pages'))->not->toContain('user_id');

    $this->actingAs($this->seo)->get('/admin/seo')->assertInertia(fn (AssertableInertia $p) => $p->where('missing.data.0.path', '/old-page')->where('missing.data.0.own', 1));
    $this->delete('/admin/seo/missing/'.$page->ulid)->assertRedirect();
    expect(MissingPage::query()->count())->toBe(0);
});

it('never notes addresses that can reveal something', function (string $path) {
    ($this->follow)($path, 'http://localhost/about')->assertNotFound();
    expect(MissingPage::query()->count())->toBe(0);
})->with(['/profile/nobody', '/PROFILE/nobody', '/admin/nothing', '/app/nothing', '/build/x']);

it('does not name a private profile that someone linked to', function () {
    $user = issuedMember();
    profileOf($user)->update(['visibility' => 'private']);
    ($this->follow)('/profile/'.profileOf($user)->username, 'https://elsewhere.example/')->assertNotFound();
    expect(MissingPage::query()->count())->toBe(0);
});

it('forgets addresses after 90 days and stops at a limit', function () {
    foreach ([89, 91] as $days) {
        $page = MissingPage::query()->create(['path' => "/gone-{$days}"]);
        DB::table('missing_pages')->where('id', $page->id)->update(['last_seen_at' => now()->subDays($days)]);
    }
    $this->artisan('seo:purge-missing-pages')->assertSuccessful();
    expect(MissingPage::query()->pluck('path')->all())->toBe(['/gone-89']);

    DB::table('missing_pages')->insert(array_map(fn (int $i) => ['ulid' => (string) Str::ulid(), 'path' => "/p{$i}"], range(1, 999)));
    ($this->follow)('/one-more', 'http://localhost/about');
    ($this->follow)('/p5', 'http://localhost/about');
    expect(MissingPage::query()->count())->toBe(1000)->and(MissingPage::query()->where('path', '/p5')->sole()->from_own_pages)->toBe(1);
});

it('redirects an old address, counts it and records who made it', function () {
    ($this->follow)('/old-list', 'http://localhost/about');
    ($this->add)('http://localhost/old-list/', '/journals')->assertSessionHasNoErrors();
    expect(MissingPage::query()->count())->toBe(0);
    auth()->logout();
    ($this->follow)('/old-list?x=1')->assertStatus(301)->assertRedirect('/journals');

    $redirect = Redirect::query()->sole();
    expect($redirect->hits)->toBe(1)->and($redirect->created_by)->toBe($this->seo->id)->and(AuditLog::query()->where('action', 'redirect.created')->count())->toBe(1);
    $this->actingAs($this->seo)->delete('/admin/seo/redirects/'.$redirect->ulid)->assertRedirect();
    ($this->follow)('/old-list')->assertNotFound();
    expect(AuditLog::query()->where('action', 'redirect.deleted')->count())->toBe(1);
});

it('refuses a redirect that is unsafe or pointless', function (string $from, string $to, string $field) {
    ($this->add)('/taken', '/journals');
    ($this->add)($from, $to)->assertSessionHasErrors($field);
    expect(Redirect::query()->count())->toBe(1);
})->with([
    'another site' => ['/old', 'https://evil.example/', 'to'],
    'another site, short form' => ['/old', '//evil.example/x', 'to'],
    'a script' => ['/old', 'javascript:alert(1)', 'to'],
    'no page there' => ['/old', '/nothing-here', 'to'],
    'a chain' => ['/old', '/taken', 'to'],
    'signed-in area' => ['/old', '/admin/members', 'to'],
    'no such organization' => ['/old', '/organization/nobody', 'to'],
    'a page that exists' => ['/about', '/journals', 'from'],
    'the home page' => ['/', '/journals', 'from'],
    'a member' => ['/profile/someone', '/journals', 'from'],
    'an ID' => ['/verify/ABC', '/journals', 'from'],
    'twice' => ['/taken', '/about', 'from'],
]);

it('marks a redirect whose page has gone, and lists former addresses that lead nowhere', function () {
    $org = organization(['official_name' => 'Fading College', 'slug' => 'fading-college']);
    app(Slugs::class)->remember($org, 'old-fading');
    ($this->add)('/fading', '/organization/fading-college')->assertSessionHasNoErrors();
    $see = fn (bool $broken, array $former) => $this->actingAs($this->seo)->get('/admin/seo')->assertInertia(fn (AssertableInertia $p) => $p->where('redirects.data.0.broken', $broken)->where('former', $former));
    $see(false, []);
    $org->update(['status' => 'suspended']);
    $see(true, ['/organization/old-fading']);
});

it('counts what may be listed, says why others are not, and finds pages that look the same', function () {
    foreach (['twin-one', 'twin-two'] as $slug) {
        $org = organization(['official_name' => 'Twin University', 'slug' => $slug, 'city' => 'Leiden', 'country_code' => 'NL', 'description' => $slug === 'twin-one' ? 'We teach.' : null]);
        claimOrganization($org, member())->forceFill(['verification_status' => 'verified'])->save();
    }
    organization(['official_name' => 'Nobody College', 'slug' => 'nobody-college'])->forceFill(['created_via' => 'ror_import'])->save();
    $new = issuedMember([], ['display_name' => 'Nina New', 'visibility' => 'public']);
    $new->preferences->update(['indexing_opt_in' => true]);
    $thin = issuedMember([], ['display_name' => 'Theo Thin', 'visibility' => 'public', 'headline' => null, 'bio' => null]);
    $thin->preferences->update(['indexing_opt_in' => true]);
    $thin->forceFill(['created_at' => now()->subDays(30)])->save();
    issuedMember([], ['display_name' => 'Olaf Out']);

    $this->artisan('seo:check')->assertSuccessful();
    $result = app(PageCheck::class)->last();
    expect($result['listed']['profiles'])->toBe(0)->and($result['left_out']['profiles'])->toMatchArray(['new' => 1, 'headline' => 1, 'work_or_bio' => 1])->not->toHaveKey('opted_out')
        ->and($result['listed']['organizations'])->toBe(2)->and($result['left_out']['organizations'])->toBe(['unclaimed' => 1])
        ->and($result['same_title'])->toBe(['total' => 1, 'examples' => [[url('/organization/twin-one'), url('/organization/twin-two')]]])
        ->and($result['no_description'])->toBe(['total' => 1, 'examples' => [url('/organization/twin-two')]])
        ->and(json_encode($result))->not->toContain('Theo')->not->toContain('Nina');
    $this->actingAs($this->seo)->get('/admin/seo')->assertInertia(fn (AssertableInertia $p) => $p->where('check.same_title.total', 1));
});

it('starts the jobs from the page, and writes no sitemaps for a hidden site', function () {
    $this->actingAs($this->seo)->post('/admin/seo/run/check')->assertRedirect()->assertSessionHas('success');
    expect(app(PageCheck::class)->last())->not->toBeNull();
    $this->post('/admin/seo/run/sitemaps')->assertSessionHas('error');
    $this->post('/admin/seo/run/migrate')->assertNotFound();
});

it('warns when the sitemaps are old', function () {
    $this->app->detectEnvironment(fn () => 'production');
    app(Settings::class)->set(['seo.allow_indexing' => true]);
    $late = fn (bool $late) => $this->actingAs($this->seo)->get('/admin/seo')->assertInertia(fn (AssertableInertia $p) => $p->where('status.open', true)->where('sitemap.late', $late));
    $late(true);
    $this->artisan('sitemaps:build');
    $late(false);
    $this->travel(4)->hours();
    $late(true);
});
