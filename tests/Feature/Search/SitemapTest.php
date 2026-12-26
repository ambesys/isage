<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Search\Sitemaps\SitemapFiles;

beforeEach(function () {
    Storage::fake('local');
    $this->open = function (): void {
        settings()->set(['seo.allow_indexing' => true]);
        app()->detectEnvironment(fn () => 'production');
    };
    $this->ready = function (): User {
        $user = issuedMember([], ['headline' => 'Chemist of glaciers']);
        $user->forceFill(['created_at' => now()->subDays(8)])->save();
        $user->preferences->update(['indexing_opt_in' => true]);
        $work = new OrganizationAffiliation(['position_title' => 'Lecturer', 'organization_name_text' => 'Glacier Institute', 'is_current' => true]);
        $work->user_id = $user->id;
        $work->save();
        DB::table('profile_subjects')->insert(['user_id' => $user->id, 'subject_area_id' => SubjectArea::query()->where('level', 4)->value('id'), 'sort_order' => 0]);

        return $user->fresh();
    };
    /** @return array<int, string> every address in every sitemap that the index names */
    $this->listed = function (): array {
        $this->artisan('sitemaps:build')->assertSuccessful();
        auth()->logout();
        $all = [];
        foreach (simplexml_load_string($this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent())->sitemap as $file) {
            foreach (simplexml_load_string($this->get((string) $file->loc)->assertOk()->getContent())->url as $url) {
                $all[] = (string) $url->loc;
            }
        }

        return $all;
    };
});

it('has no sitemaps while the site is hidden, and lets crawlers read noindex', function () {
    $this->artisan('sitemaps:build')->assertSuccessful();
    $this->get('/sitemap.xml')->assertNotFound();
    expect($this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent())->toBe("User-agent: *\nDisallow:\n");

    ($this->open)();
    ($this->listed)();
    settings()->set(['seo.allow_indexing' => false]);
    $this->get('/sitemap.xml')->assertNotFound(); // at once, before the next run
    $this->get('/sitemaps/pages-1.xml')->assertNotFound();
    $this->artisan('sitemaps:build')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('sitemaps'))->toBe([]);
});

it('lists exactly the pages that search engines may index', function () {
    $ada = ($this->ready)();
    $shy = ($this->ready)();
    $shy->preferences->update(['indexing_opt_in' => false]);
    $rep = member();
    $verified = organization(['official_name' => 'Verified University', 'slug' => 'verified-university', 'verification_status' => 'verified'], $rep);
    $pending = organization(['slug' => 'pending-university'], $rep);
    $unclaimed = organization(['slug' => 'unclaimed-university', 'created_via' => 'ror_import']);
    $journal = organization(['slug' => 'journal-of-tests', 'organization_type_id' => DB::table('organization_types')->where('code', 'academic_journal')->value('id')], $rep);
    foreach (['Listed work' => 'confirmed', 'Unchecked work' => null] as $title => $status) {
        $this->actingAs($ada)->post('/app/publications/manual', ['type' => 'thesis', 'title' => $title, 'role' => 'author', 'authors' => ['Ada Lovelace'], 'author' => 0, 'container' => 'Example University', 'year' => 1998])->assertSessionHasNoErrors();
        $status && PublicationClaim::query()->latest('id')->firstOrFail()->forceFill(['status' => $status])->save();
    }
    ($this->open)();

    $listed = ($this->listed)();
    $page = fn ($org) => route('organizations.show', $org->slug);
    expect($listed)->toContain(url('/'), url('/about'), profileOf($ada)->publicUrl(), $page($verified), $page($journal), url('/universities'), url('/journals'), Publication::query()->where('title', 'Listed work')->sole()->publicUrl())
        ->not->toContain(profileOf($shy)->publicUrl())->not->toContain($page($pending))->not->toContain($page($unclaimed))
        ->not->toContain(Publication::query()->where('title', 'Unchecked work')->sole()->publicUrl())
        ->not->toContain(url('/researchers'))->not->toContain(url('/publications'))->not->toContain(url('/colleges'))
        ->and(array_unique($listed))->toHaveCount(count($listed));

    foreach ($listed as $url) {
        $this->get($url)->assertOk()->assertSee('<meta name="robots" content="index,follow">', false)->assertSee('<link rel="canonical" href="'.$url.'">', false);
    }
});

it('drops a member who changes their mind', function () {
    $ada = ($this->ready)();
    ($this->open)();
    expect(($this->listed)())->toContain(profileOf($ada)->publicUrl());

    $ada->preferences->update(['indexing_opt_in' => false]);
    expect(($this->listed)())->not->toContain(profileOf($ada)->publicUrl());
    $this->get('/sitemaps/profiles-1.xml')->assertNotFound();
    expect(Storage::disk('local')->directories('sitemaps'))->toHaveCount(1);
});

it('splits long lists', function () {
    ($this->open)();
    $counts = app(SitemapFiles::class)->build(perFile: 3);
    expect($counts['pages'])->toBeGreaterThan(6);
    $files = simplexml_load_string($this->get('/sitemap.xml')->getContent());
    expect(count($files->sitemap))->toBe((int) ceil($counts['pages'] / 3))
        ->and((string) $files->sitemap[1]->loc)->toBe(url('/sitemaps/pages-2.xml'));
    $this->get('/sitemaps/pages-2.xml')->assertOk();
    $this->get('/sitemaps/pages-99.xml')->assertNotFound();
    $this->get('/sitemaps/current.xml')->assertNotFound();
});

it('closes private areas in robots.txt but not pages that say noindex', function () {
    ($this->open)();
    expect($this->get('/robots.txt')->getContent())->not->toContain('Sitemap:');
    ($this->listed)();
    $this->get('/robots.txt')->assertSee("Disallow: /app/\n", false)->assertSee("Disallow: /search\n", false)->assertSee('Sitemap: '.url('/sitemap.xml'), false)
        ->assertDontSee('/researchers');
});

it('closes the site to AI crawlers by group', function () {
    ($this->open)();
    $this->get('/robots.txt')->assertSee('User-agent: GPTBot')->assertSee("User-agent: Amazonbot\nDisallow: /\n", false)->assertDontSee('PerplexityBot');
    $this->get('/privacy')->assertSee('We ask companies that train AI models not to collect');
    settings()->set(['seo.allow_ai_answers' => false]);
    $this->get('/robots.txt')->assertSee('User-agent: PerplexityBot');
    settings()->set(['seo.allow_ai_training' => true]);
    $this->get('/robots.txt')->assertDontSee('GPTBot');
    $this->get('/privacy')->assertSee('may collect the pages that search engines may list');
});
