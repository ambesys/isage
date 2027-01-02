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
        'organizations' => ['Alpha University', 'Beta College', 'Gamma Lab', 'Zeta Works'], 'universities' => ['Alpha University'], 'colleges' => ['Beta College'],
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
        $this->get('/organizations?'.$query)->assertOk()->assertSee('Alpha University')->assertSee('Verified organization')->assertDontSee('Beta College');
    }
    foreach (['type=nonsense', 'type=academic_journal', 'country=XX', 'status=nonsense'] as $query) {
        $this->get('/organizations?'.$query)->assertOk()->assertSee('Nothing matches')->assertDontSee('Alpha University');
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

    $this->get('/research-organizations')->assertSee('Unclaimed Institute')->assertDontSee('Unclaimed page')->assertDontSee('Verified organization</p>', false);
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

it('also searches the full list of institutions, without making pages', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'University of Testbridge', 'city' => 'Testbridge']);
    rorTestRecord('https://ror.org/02mhbdp94', ['name' => 'Universidad de Testbridge', 'country_code' => 'CO', 'city' => 'Bogota']);
    rorTestRecord('https://ror.org/05dxps055', ['name' => 'Closed Testbridge College', 'status' => 'inactive']);
    commitForSearch();

    $this->get('/organizations')->assertSee('search all 2 organizations above')->assertDontSee('Testbridge')->assertViewHas('robots', 'noindex,follow');
    $this->get('/organizations?q=testbridge')->assertOk()->assertSee('University of Testbridge')->assertSee('Universidad de Testbridge')->assertDontSee('Closed Testbridge')
        ->assertSee('Testbridge, United Kingdom')->assertSee('href="https://ror.org/013meh722"', false)->assertSee('/app/profile/edit/affiliations?add=affiliations&amp;ror=013meh722', false)->assertSee('I work or study here')
        ->assertDontSee('Nothing matches this search')->assertViewHas('robots', 'noindex,follow');
    $this->get('/organizations?q=testbridge&country=CO')->assertSee('Universidad de Testbridge')->assertDontSee('University of Testbridge');
    $this->get('/organizations?q=https://ror.org/013meh722')->assertSee('University of Testbridge')->assertDontSee('Universidad');
    foreach (['/organizations?q=testbridge&status=verified', '/organizations?q=testbridge&type=university', '/organizations?q=nowhere', '/universities?q=testbridge', '/organizations?q=05dxps055'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('University of Testbridge')->assertDontSee('Closed Testbridge')->assertSee('Nothing matches this search');
    }
    expect(Organization::query()->count())->toBe(0);
});

it('shows an institution once, as soon as it has a page here, and not at all while that page is hidden', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'University of Testbridge']);
    $org = ($this->org)('University of Testbridge', 'university');
    $org->identifiers()->create(['type' => 'ror', 'value' => 'https://ror.org/013meh722', 'status' => 'imported', 'source' => 'registry', 'exclusive_key' => 'ror:https://ror.org/013meh722']);
    commitForSearch();

    $this->get('/organizations?q=testbridge')->assertSee('/organization/university-of-testbridge')->assertDontSee('id="registry"', false);
    $org->forceFill(['status' => 'suspended'])->save();
    commitForSearch();
    $this->get('/organizations?q=testbridge')->assertDontSee('id="registry"', false)->assertDontSee('/organization/university-of-testbridge');
});

it('also searches the full list of journals by title and ISSN', function () {
    DB::table('crossref_journals')->insert([
        ['id' => 1, 'title' => 'Annals of Testing', 'publisher' => 'Any Press', 'issn_print' => '2049-3630', 'issn_online' => null],
        ['id' => 2, 'title' => 'Testing Letters', 'publisher' => 'Other Press', 'issn_print' => null, 'issn_online' => '0028-0836'],
    ]);
    commitForSearch();

    $this->get('/journals?q=testing')->assertSee('Annals of Testing')->assertSee('Any Press')->assertSee('ISSN 2049-3630')->assertSee('Testing Letters')
        ->assertSee('/app/organizations/propose?issn=2049-3630', false)->assertViewHas('robots', 'noindex,follow');
    $this->get('/journals?q=0028-0836')->assertSee('Testing Letters')->assertDontSee('Annals of Testing');

    // The print and online number of a journal are one kind of number.
    $journal = ($this->org)('My Letters', 'academic_journal');
    $journal->identifiers()->create(['type' => 'issn_print', 'value' => '0028-0836', 'status' => 'self_reported', 'source' => 'member', 'exclusive_key' => IdentifierTypes::organization()->exclusiveKey('issn_print', '0028-0836')]);
    $this->get('/journals?q=testing')->assertSee('Annals of Testing')->assertDontSee('Testing Letters');
});

it('opens the claim and registration forms with the chosen entry', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'University of Testbridge', 'city' => 'Testbridge']);
    rorTestRecord('https://ror.org/05dxps055', ['name' => 'Closed College', 'status' => 'inactive']);
    DB::table('crossref_journals')->insert(['id' => 1, 'title' => 'Annals of Testing', 'publisher' => 'Any Press', 'issn_print' => '2049-3630', 'issn_online' => null]);

    $this->get('/app/organizations/claim?ror=013meh722')->assertRedirect('/login');
    $this->actingAs(issuedMember());
    $this->get('/app/organizations/claim?ror=013meh722')->assertInertia(fn ($p) => $p->where('organization.ror_id', 'https://ror.org/013meh722')->where('organization.ulid', null)->where('organization.place', 'Testbridge, United Kingdom'));
    foreach (['05dxps055', 'nonsense', '02mhbdp94'] as $id) {
        $this->get('/app/organizations/claim?ror='.$id)->assertOk()->assertInertia(fn ($p) => $p->where('organization', null));
    }
    $this->get('/app/organizations/propose?issn=2049-3630')->assertInertia(fn ($p) => $p->where('journal.name', 'Annals of Testing')->where('journal.issn_print', '2049-3630'));
    $this->get('/app/organizations/propose?issn=1234-5678')->assertInertia(fn ($p) => $p->where('journal', null));
    expect(Organization::query()->count())->toBe(0);

    $this->post('/app/organizations/claim', ['organization' => ['ulid' => null, 'ror_id' => 'https://ror.org/013meh722', 'name' => 'University of Testbridge'], 'claimant_position' => 'Registrar', 'statement' => 'I run the registry office.', 'authority_confirmed' => true])->assertSessionHasNoErrors();
    $this->get('/app/organizations/claim?ror=013meh722')->assertInertia(fn ($p) => $p->where('organization.ror_id', null)->whereNot('organization.ulid', null));
});

it('starts with an A to Z list of the visitor\'s country while few organizations have a page', function () {
    foreach (['Beta College' => '02mhbdp94', 'Alpha University' => '013meh722'] as $name => $id) {
        rorTestRecord('https://ror.org/'.$id, ['name' => $name, 'country_code' => 'IN', 'city' => 'Pune']);
    }
    rorTestRecord('https://ror.org/05dxps055', ['name' => 'Alpha Company', 'country_code' => 'IN', 'types' => ['company']]);
    rorTestRecord('https://ror.org/01an7q238', ['name' => 'Dutch University', 'country_code' => 'NL']);

    $this->get('/organizations')->assertDontSee('id="registry"', false)->assertSee('Choose a country to start')->assertDontSee('Nothing is listed here yet'); // country unknown
    $this->get('/organizations', ['CF-IPCountry' => 'IN'])->assertSee('Universities and colleges: India')->assertSeeInOrder(['Alpha University', 'Beta College'])->assertSee('2 names')
        ->assertDontSee('Alpha Company')->assertDontSee('Dutch University')->assertDontSee('Nothing is listed here yet')->assertViewHas('robots', 'noindex,follow');
    $this->get('/organizations?country=NL', ['CF-IPCountry' => 'IN'])->assertSee('Dutch University')->assertDontSee('Alpha University')->assertDontSee('Nothing matches');
    $this->get('/organizations', ['CF-IPCountry' => 'XX'])->assertOk()->assertDontSee('id="registry"', false);
    $this->get('/organizations?list=9', ['CF-IPCountry' => 'IN'])->assertOk();
    $this->get('/organizations')->assertViewHas('options', fn (array $o) => array_keys($o['country']['values']) === ['IN', 'NL']); // only where there is something to see

    foreach (range(1, 24) as $n) {
        ($this->org)("Own University {$n}", 'university');
    }
    $this->get('/organizations', ['CF-IPCountry' => 'IN'])->assertSee('24 organizations')->assertDontSee('id="registry"', false)->assertViewHas('robots', null);
});

it('goes through a long list page by page', function () {
    foreach (range(1, 30) as $n) {
        rorTestRecord(sprintf('https://ror.org/0%08d', $n), ['name' => sprintf('Testford College %02d', $n), 'country_code' => 'IN']);
    }

    $this->get('/organizations?country=IN')->assertSee('Testford College 24')->assertDontSee('Testford College 25')->assertSee('country=IN&amp;list=2', false)->assertSee('Page 1 of 2');
    $this->get('/organizations?country=IN&list=2')->assertSee('Testford College 25')->assertDontSee('Testford College 24');
});

it('lists journals by their first letter', function () {
    DB::table('crossref_journals')->insert([
        ['id' => 1, 'title' => 'Annals of Testing', 'publisher' => 'Any Press', 'issn_print' => '2049-3630', 'issn_online' => null],
        ['id' => 2, 'title' => 'Testing Letters', 'publisher' => 'Other Press', 'issn_print' => null, 'issn_online' => '0028-0836'],
    ]);

    $this->get('/journals')->assertSee('Journals from A to Z')->assertSee('Annals of Testing')->assertDontSee('Testing Letters')->assertSee('/journals?letter=T', false)->assertViewHas('robots', 'noindex,follow');
    $this->get('/journals?letter=t')->assertSee('Testing Letters')->assertDontSee('Annals of Testing');
    foreach (['%25', 'ab', '1'] as $wrong) {
        $this->get('/journals?letter='.$wrong)->assertOk()->assertSee('Annals of Testing')->assertDontSee('Testing Letters');
    }
});

it('says what the registry knows about an institution, and skips what is not usable', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'Testbridge Institute of Technology', 'aliases' => ['Instituto de Testbridge', 'TIT-LONG', 'TIT'], 'types' => ['funder', 'education'], 'website' => 'https://www.testbridge.example/en']);
    rorTestRecord('https://ror.org/02mhbdp94', ['name' => 'Testbridge Fund', 'types' => ['funder'], 'website' => 'javascript:alert(1)']);
    commitForSearch();

    $this->get('/organizations?q=testbridge')->assertSee('TIT · Education')->assertDontSee('Instituto de Testbridge')
        ->assertSee('href="https://www.testbridge.example/en"', false)->assertSee('testbridge.example</a>', false)->assertSee('Testbridge Fund')->assertDontSee('javascript:', false);
});

it('sends the old address of the list to the new one, with its filters', function () {
    $this->get('/institutions?q=alpha&country=IN')->assertStatus(301)->assertRedirect(url('/organizations?country=IN&q=alpha'));
});
