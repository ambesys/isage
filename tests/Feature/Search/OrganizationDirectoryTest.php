<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Services\Slugs;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Models\OrganizationAffiliation;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->org = fn (string $name, string $type, array $attrs = []): Organization => organization($attrs + [
        'official_name' => $name, 'slug' => Str::slug($name), 'organization_type_id' => OrganizationType::query()->where('code', $type)->value('id'),
    ]);
    $this->worksAt = function (User $user, Organization $org, string $title = 'Fellow', bool $current = true): OrganizationAffiliation {
        $a = new OrganizationAffiliation(['position_title' => $title, 'organization_id' => $org->id, 'is_current' => $current]);
        $a->user_id = $user->id;
        $a->save();

        return $a;
    };
    $this->person = fn (string $name, array $profile = []) => issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null] + $profile);
});

it('lists each organization in the directories of its type', function () {
    foreach (['Alpha University' => 'university', 'Beta College' => 'college', 'Gamma Lab' => 'laboratory', 'Delta Journal' => 'academic_journal', 'Epsilon Press' => 'publishing_house', 'Zeta Works' => 'company'] as $name => $type) {
        ($this->org)($name, $type);
    }
    ($this->org)('Hidden University', 'university', ['status' => 'pending']);
    $all = ['Alpha University', 'Beta College', 'Gamma Lab', 'Delta Journal', 'Epsilon Press', 'Zeta Works', 'Hidden University'];

    foreach ([
        'institutions' => ['Alpha University', 'Beta College', 'Gamma Lab', 'Zeta Works'], 'universities' => ['Alpha University'], 'colleges' => ['Beta College'],
        'research-organizations' => ['Gamma Lab'], 'journals' => ['Delta Journal'], 'publishers' => ['Epsilon Press'],
    ] as $path => $listed) {
        $page = $this->get('/'.$path)->assertOk();
        foreach ($all as $name) {
            in_array($name, $listed, true) ? $page->assertSee($name) : $page->assertDontSee($name);
        }
    }
});

it('filters by type, country and verified status', function () {
    ($this->org)('Alpha University', 'university', ['country_code' => 'IN'])->forceFill(['verification_status' => 'verified', 'created_via' => 'registration'])->save();
    ($this->org)('Beta College', 'college', ['country_code' => 'NL']);

    foreach (['type=university', 'country=in', 'status=verified', 'type=university&country=IN&status=verified'] as $query) {
        $this->get('/institutions?'.$query)->assertOk()->assertSee('Alpha University')->assertSee('Verified organization')->assertDontSee('Beta College');
    }
    foreach (['type=nonsense', 'type=academic_journal', 'country=XX', 'status=nonsense'] as $query) {
        $this->get('/institutions?'.$query)->assertOk()->assertSee('Nothing matches')->assertDontSee('Alpha University');
    }
});

it('finds a journal by its ISSN, and hides numbers under dispute', function () {
    $journal = ($this->org)('Delta Journal', 'academic_journal');
    $issn = $journal->identifiers()->create(['type' => 'issn_print', 'value' => '2049-3630', 'status' => 'self_reported', 'source' => 'member']);
    expect(IdentifierTypes::organization('academic_journal')->has('issn_print'))->toBeTrue();

    commitForSearch();
    $this->get('/journals?q=2049-3630')->assertSee('Delta Journal')->assertSee('ISSN 2049-3630')->assertSee('We do not rank');
    $issn->update(['status' => 'disputed']);
    commitForSearch();
    $this->get('/journals?q=2049-3630')->assertDontSee('Delta Journal');
    $this->get('/journals')->assertSee('Delta Journal')->assertDontSee('2049-3630');
});

it('says when nobody manages a page', function () {
    ($this->org)('Unclaimed Institute', 'research_institute', ['created_via' => 'ror_import']);

    $this->get('/research-organizations')->assertSee('Unclaimed Institute')->assertSee('Unclaimed page')->assertDontSee('Verified organization</p>', false);
});

it('offers only the plain first page to search engines', function () {
    $this->get('/universities')->assertViewHas('robots', 'noindex,follow'); // still empty
    ($this->org)('Alpha University', 'university');

    $this->get('/universities')->assertViewHas('robots', null);
    foreach (['?country=NL', '?q=alpha', '?page=2', '?type=university'] as $query) {
        $this->get('/universities'.$query)->assertViewHas('robots', 'noindex,follow');
    }
});

it('lists the current people of an organization, following their settings', function () {
    $org = ($this->org)('Alpha University', 'university');
    ($this->worksAt)($olga = ($this->person)('Olga Open'), $org, 'Glaciologist');
    $olga->preferences->update(['indexing_opt_in' => true]); // the organization page names only these to visitors
    ($this->worksAt)(($this->person)('Mona Members', ['visibility' => 'members']), $org);
    ($this->worksAt)(($this->person)('Fiona Former'), $org, 'Fellow', false);
    ($this->worksAt)($hidden = ($this->person)('Hedda Hidden'), $org);
    ($this->worksAt)(($this->person)('Else Elsewhere'), ($this->org)('Beta College', 'college'));
    $this->actingAs($hidden)->put('/app/profile/visibility', ['sections' => ['affiliations' => 'private']])->assertRedirect();
    auth()->logout();

    foreach (['/organization/alpha-university', '/organization/alpha-university/people'] as $url) {
        $this->get($url)->assertOk()->assertSee('Olga Open')->assertSee('Glaciologist')
            ->assertDontSee('Mona Members')->assertDontSee('Fiona Former')->assertDontSee('Hedda Hidden')->assertDontSee('Else Elsewhere');
    }
    $this->get('/organization/alpha-university/people')->assertSee('<meta name="robots" content="noindex', false);
    $this->actingAs($this->person->call($this, 'Reader'))->get('/organization/alpha-university/people')
        ->assertSee('Olga Open')->assertSee('Mona Members')->assertDontSee('Hedda Hidden');
    expect($olga->fresh())->not->toBeNull();
});

it('shows a badge only for the workplace on the card', function () {
    $alpha = ($this->org)('Alpha University', 'university');
    $beta = ($this->org)('Beta College', 'college');
    $olga = ($this->person)('Olga Open');
    $olga->preferences->update(['indexing_opt_in' => true]);
    $atAlpha = ($this->worksAt)($olga, $alpha, 'Glaciologist');
    ($this->worksAt)($olga, $beta, 'Volunteer');
    $this->mock(ClaimBadges::class, function ($mock) use ($atAlpha) {
        $mock->shouldReceive('forItems')->andReturnUsing(fn ($section, $ids) => $section === 'affiliations' && in_array($atAlpha->id, $ids, true) ? [$atAlpha->id => ['Email at alpha.example confirmed']] : []);
        $mock->shouldReceive('summary')->andReturn('Affiliation confirmed');
    });

    $this->get('/organization/alpha-university/people')->assertSee('Glaciologist')->assertSee('Email at alpha.example confirmed');
    $this->get('/organization/beta-college/people')->assertSee('Volunteer')->assertDontSee('confirmed</p>', false)->assertDontSee('alpha.example');
    $this->get('/organization/beta-college')->assertSee('Volunteer')->assertSee('Self-reported')->assertDontSee('alpha.example');
});

it('has no people page for a hidden organization, and follows an old address', function () {
    ($this->org)('Hidden University', 'university', ['status' => 'pending']);
    $org = ($this->org)('Alpha University', 'university');
    app(Slugs::class)->remember($org, 'old-alpha');

    $this->get('/organization/hidden-university/people')->assertNotFound();
    $this->get('/organization/nothing/people')->assertNotFound();
    $this->get('/organization/old-alpha/people')->assertRedirect('/organization/alpha-university/people')->assertStatus(301);
    $this->get('/organization/alpha-university/people')->assertOk()->assertSee('Nothing is listed here yet');
    $this->get('/organization/alpha-university')->assertOk()->assertDontSee('id="people"', false);
});
