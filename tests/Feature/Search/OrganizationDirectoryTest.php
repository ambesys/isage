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

it('also searches the full list of institutions, without making pages', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'University of Testbridge', 'city' => 'Testbridge']);
    rorTestRecord('https://ror.org/02mhbdp94', ['name' => 'Universidad de Testbridge', 'country_code' => 'CO', 'city' => 'Bogota']);
    rorTestRecord('https://ror.org/05dxps055', ['name' => 'Closed Testbridge College', 'status' => 'inactive']);
    commitForSearch();

    $this->get('/institutions')->assertSee('You can also search 2 entries from ROR')->assertDontSee('Testbridge')->assertViewHas('robots', 'noindex,follow');
    $this->get('/institutions?q=testbridge')->assertOk()->assertSee('University of Testbridge')->assertSee('Universidad de Testbridge')->assertDontSee('Closed Testbridge')
        ->assertSee('Testbridge, United Kingdom')->assertSee('href="https://ror.org/013meh722"', false)->assertSee('/app/organizations/claim?ror=013meh722', false)
        ->assertDontSee('Nothing matches this search')->assertViewHas('robots', 'noindex,follow');
    $this->get('/institutions?q=testbridge&country=CO')->assertSee('Universidad de Testbridge')->assertDontSee('University of Testbridge');
    $this->get('/institutions?q=https://ror.org/013meh722')->assertSee('University of Testbridge')->assertDontSee('Universidad');
    foreach (['/institutions?q=testbridge&status=verified', '/institutions?q=testbridge&type=university', '/institutions?q=nowhere', '/universities?q=testbridge', '/institutions?q=05dxps055'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('University of Testbridge')->assertDontSee('Closed Testbridge')->assertSee('Nothing matches this search');
    }
    expect(Organization::query()->count())->toBe(0);
});

it('shows an institution once, as soon as it has a page here, and not at all while that page is hidden', function () {
    rorTestRecord('https://ror.org/013meh722', ['name' => 'University of Testbridge']);
    $org = ($this->org)('University of Testbridge', 'university');
    $org->identifiers()->create(['type' => 'ror', 'value' => 'https://ror.org/013meh722', 'status' => 'imported', 'source' => 'registry', 'exclusive_key' => 'ror:https://ror.org/013meh722']);
    commitForSearch();

    $this->get('/institutions?q=testbridge')->assertSee('/organization/university-of-testbridge')->assertDontSee('id="registry"', false);
    $org->forceFill(['status' => 'suspended'])->save();
    commitForSearch();
    $this->get('/institutions?q=testbridge')->assertDontSee('id="registry"', false)->assertDontSee('/organization/university-of-testbridge');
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
