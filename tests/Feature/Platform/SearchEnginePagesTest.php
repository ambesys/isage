<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileLink;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Shared\Support\JsonLd;

/** The Schema.org nodes of a page by type, or an empty array. */
function schemaNodes(TestResponse $page): array
{
    if (! preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $page->getContent(), $m)) {
        return [];
    }
    $data = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    expect($data['@context'])->toBe('https://schema.org');

    return collect($data['@graph'])->keyBy('@type')->all();
}

beforeEach(function () {
    /** A member whose profile is ready for search engines. */
    $this->ready = function (array $profile = []): User {
        $user = issuedMember([], $profile + ['headline' => 'Chemist of glaciers', 'city' => 'Leiden', 'country_code' => 'NL']);
        $user->forceFill(['created_at' => now()->subDays(8)])->save();
        $user->preferences->update(['indexing_opt_in' => true]);
        $work = new OrganizationAffiliation(['position_title' => 'Senior Lecturer', 'organization_name_text' => 'Glacier Institute', 'is_current' => true]);
        $work->user_id = $user->id;
        $work->save();
        $this->actingAs($user)->put('/app/profile/subjects', ['subjects' => [SubjectArea::query()->where('level', SubjectArea::TOPIC)->value('slug')]])->assertSessionHasNoErrors();
        auth()->logout();

        return $user->fresh();
    };
    $this->profile = fn (User $user) => $this->get(profileOf($user)->publicUrl())->assertOk();
});

it('lets search engines list a profile only when every condition holds', function (?Closure $break) {
    $user = ($this->ready)();
    ($this->profile)($user)->assertViewHas('robots', null);
    if ($break === null) {
        return;
    }

    $break->call($this, $user);
    auth()->logout();
    $page = ($this->profile)($user)->assertViewHas('robots', 'noindex,follow');
    expect(schemaNodes($page))->toBe([]);
})->with([
    'all hold' => [null],
    'no permission' => [fn (User $u) => $u->preferences->update(['indexing_opt_in' => false])],
    'new account' => [fn (User $u) => $u->forceFill(['created_at' => now()->subDays(6)])->save()],
    'test account' => [fn (User $u) => $u->forceFill(['is_demo' => true])->save()],
    'no membership' => [fn (User $u) => DB::table('memberships')->where('user_id', $u->id)->update(['status' => 'suspended'])],
    'no headline' => [fn (User $u) => profileOf($u)->update(['headline' => null])],
    'hidden role' => [fn (User $u) => $this->actingAs($u)->put('/app/profile/visibility', ['sections' => ['roles' => 'members']])->assertRedirect()],
    'hidden subjects' => [fn (User $u) => $this->actingAs($u)->put('/app/profile/visibility', ['sections' => ['subjects' => 'members']])->assertRedirect()],
    'hidden workplace and a short bio' => [fn (User $u) => $this->actingAs($u)->put('/app/profile/visibility', ['sections' => ['affiliations' => 'members']])->assertRedirect()],
]);

it('describes a member with public facts and checked links only', function () {
    $user = ($this->ready)();
    foreach ([['orcid', '0000-0002-1825-0097', 'verified', 'public'], ['github', 'typed-only', 'self_reported', 'public'], ['scopus', '7004212771', 'staff_reviewed', 'members']] as [$type, $value, $status, $level]) {
        $link = new ProfileLink(['type' => $type, 'value' => $value]);
        $link->forceFill(['user_id' => $user->id, 'visibility' => $level])->save();
        $link->forceFill(['status' => $status])->save(); // a new link always starts as self-reported
    }

    $page = ($this->profile)($user)->assertSee('<title>Ada Lovelace – Senior Lecturer at Glacier Institute', false)->assertSee('content="profile"', false);
    $person = schemaNodes($page)['ProfilePage']['mainEntity'];
    expect($person)->toMatchArray(['@type' => 'Person', 'name' => 'Ada Lovelace', 'jobTitle' => 'Senior Lecturer', 'sameAs' => ['https://orcid.org/0000-0002-1825-0097']])
        ->and($person['affiliation'])->toBe(['@type' => 'Organization', 'name' => 'Glacier Institute'])
        ->and($person['knowsAbout'])->toHaveCount(1)
        ->and(json_encode($person))->not->toContain($user->email)->not->toContain('typed-only')->not->toContain('7004212771');
});

it('tells search engines the same whoever looks', function () {
    $user = ($this->ready)(['bio' => str_repeat('Long public biography. ', 12)]);
    $this->actingAs($user)->put('/app/profile/visibility', ['sections' => ['affiliations' => 'members']])->assertRedirect();

    foreach ([$user, issuedMember()] as $viewer) {
        $page = $this->actingAs($viewer)->get(profileOf($user)->publicUrl())->assertSee('Glacier Institute')->assertViewHas('robots', null);
        expect(schemaNodes($page)['ProfilePage']['mainEntity'])->not->toHaveKey('affiliation');
        expect(preg_match('#<head>.*Glacier Institute.*</head>#s', $page->getContent()))->toBe(0);
    }
});

it('lists institutions once verified, journals once claimed, and unclaimed pages never', function () {
    $robots = fn ($org) => $this->get("/organization/{$org->slug}")->assertOk()->viewData('robots');
    $rep = member();
    expect($robots(organization(['created_via' => 'ror_import', 'verification_status' => 'verified'])))->toBe('noindex,follow')
        ->and($robots(organization([], $rep)))->toBe('noindex,follow')
        ->and($robots(organization(['verification_status' => 'verified'], $rep)))->toBeNull()
        ->and($robots(organization(['verification_status' => 'verified', 'is_demo' => true], $rep)))->toBe('noindex,follow');

    $journal = organization(['official_name' => 'Journal of Tests', 'organization_type_id' => DB::table('organization_types')->where('code', 'academic_journal')->value('id')], $rep);
    $journal->identifiers()->create(['type' => 'issn_print', 'value' => '2049-3630', 'status' => 'staff_reviewed', 'source' => 'member']);
    $journal->identifiers()->create(['type' => 'issn_online', 'value' => '2045-2322', 'status' => 'self_reported', 'source' => 'member']);
    $nodes = schemaNodes($this->get("/organization/{$journal->slug}")->assertViewHas('robots', null));
    expect($nodes['Periodical'])->toMatchArray(['name' => 'Journal of Tests', 'issn' => ['2049-3630']])
        ->and(array_column($nodes['BreadcrumbList']['itemListElement'], 'name'))->toBe(['Home', 'Journals', 'Journal of Tests']);
});

it('describes a university with its place', function () {
    $org = organization(['official_name' => 'Example University', 'verification_status' => 'verified'], member());
    $page = $this->get("/organization/{$org->slug}")->assertSee('<title>Example University – University, Leiden, Netherlands', false);
    expect(schemaNodes($page)['CollegeOrUniversity'])->toMatchArray(['name' => 'Example University', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Leiden', 'addressCountry' => 'NL']]);
});

it('describes a publication and links only confirmed authors to a profile', function () {
    $user = ($this->ready)();
    $this->actingAs($user)->post('/app/publications/manual', ['type' => 'journal_article', 'title' => 'Ice </script><b>x</b>', 'role' => 'author', 'authors' => ['Ada Lovelace', 'Ben Sample'], 'author' => 0, 'container' => 'Ice Journal', 'year' => 1998])->assertSessionHasNoErrors();
    auth()->logout();
    $work = Publication::query()->sole();
    expect(schemaNodes($this->get($work->publicUrl())))->toBe([]); // nobody is confirmed

    PublicationClaim::query()->sole()->forceFill(['status' => 'confirmed'])->save();
    $page = $this->get($work->publicUrl())->assertViewHas('robots', null)->assertDontSee('</script><b>', false);
    $node = schemaNodes($page)['ScholarlyArticle'];
    expect($node)->toMatchArray(['name' => 'Ice </script><b>x</b>', 'datePublished' => '1998', 'isPartOf' => ['@type' => 'Periodical', 'name' => 'Ice Journal']])
        ->and($node['author'])->toBe([['@type' => 'Person', 'name' => 'Ada Lovelace', 'url' => profileOf($user)->publicUrl()], ['@type' => 'Person', 'name' => 'Ben Sample']]);
});

it('describes the site on the home page', function () {
    $nodes = schemaNodes($this->get('/'));
    expect($nodes['Organization']['name'])->toBe(brand('name'))->and($nodes['WebSite']['potentialAction']['target']['urlTemplate'])->toEndWith('/search?q={search_term_string}')
        ->and($nodes['Organization'])->not->toHaveKey('sameAs');
    expect(schemaNodes($this->get('/about')))->toHaveKey('BreadcrumbList');
});

it('gives every public page its own title and a description', function () {
    $titles = [];
    foreach (['/', '/about', '/membership', '/privacy', '/terms', '/contact', '/join', '/credits', '/tools', '/tools/h-index', '/tools/citation', '/verify', '/search', '/topics', '/publications', '/researchers', '/educators', '/organizations', '/universities', '/colleges', '/research-organizations', '/journals', '/publishers'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect(preg_match('#<title>(.+?)</title>#', $html, $title))->toBe(1)
            ->and(preg_match('#<meta name="description" content=".{20,}">#', $html))->toBe(1, $url)->and(substr_count($html, 'rel="canonical"'))->toBe(1);
        $titles[$url] = $title[1];
    }
    expect(array_unique($titles))->toHaveCount(count($titles));
});

it('drops empty values and never invents them', function () {
    expect(json_decode(JsonLd::encode([['@type' => 'Thing', 'name' => 'A', 'x' => null, 'y' => ['z' => '']]]), true)['@graph'])->toBe([['@type' => 'Thing', 'name' => 'A']]);
});
