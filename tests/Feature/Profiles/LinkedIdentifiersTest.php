<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Enums\RoleGroup;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfilesPersonalData;
use Modules\Profiles\Support\ProfileIcons;
use Modules\Profiles\Support\ProfileSections;

beforeEach(function () {
    $this->user = member();
    $this->profile = profileOf($this->user);
    $this->add = fn (array $data) => $this->actingAs($this->user)->post('/app/profile/links', $data + ['visibility' => 'public']);
});

it('stores one form of what people paste', function (string $type, string $input, ?string $stored) {
    expect(IdentifierTypes::person()->normalise($type, $input))->toBe($stored);
})->with([
    ['orcid', ' https://orcid.org/0000-0002-1825-0097 ', '0000-0002-1825-0097'],
    ['orcid', '000000021694233x', '0000-0002-1694-233X'],
    ['orcid', '0000-0002-1825-0098', null],
    ['orcid', 'https://evil.example/0000-0002-1825-0097', null],
    ['scopus', 'https://www.scopus.com/authid/detail.uri?authorId=7004212771&origin=x', '7004212771'],
    ['researcherid', 'a-1234-2010', 'A-1234-2010'],
    ['google_scholar', 'https://scholar.google.co.in/citations?hl=en&user=AbC_12-xYz90', 'AbC_12-xYz90'],
    ['google_scholar', 'https://scholar.google.com.evil.example/citations?user=AbC_12-xYz90', null],
    ['researchgate', 'https://www.researchgate.net/profile/Maya-Example?tab=x', 'Maya-Example'],
    ['academia', 'https://university.academia.edu/MayaExample', 'university.academia.edu/MayaExample'],
    ['vidwan', 'https://vidwan.inflibnet.ac.in/profile/12345', '12345'],
    ['linkedin', 'https://uk.linkedin.com/in/maya-example/', 'maya-example'],
    ['linkedin', 'https://notlinkedin.com/in/maya-example', null],
    ['github', '@Maya-Example', 'maya-example'],
    ['x', 'https://twitter.com/MayaExample', 'mayaexample'],
    ['bluesky', '@Maya.bsky.social', 'maya.bsky.social'],
    ['bluesky', 'https://bsky.app/profile/maya.example', 'maya.example'],
    ['bluesky', 'https://evil.example/profile/maya', null],
    ['youtube', 'https://www.youtube.com/@MayaExample/videos', 'MayaExample'],
    ['youtube', 'https://www.youtube.com/watch?v=abc', null],
    ['facebook', 'https://m.facebook.com/maya.example?ref=x', 'maya.example'],
    ['facebook', 'https://www.facebook.com/profile.php?id=100001234567890&sk=about', 'profile.php?id=100001234567890'],
    ['facebook', 'https://facebook.com.evil.example/maya', null],
    ['instagram', 'https://www.instagram.com/Maya.Example/?hl=en', 'maya.example'],
    ['instagram', 'https://evil.example/maya', null],
    ['website', 'https://maya.example/#about', 'https://maya.example/#about'],
    ['website', 'javascript:alert(1)', null],
    ['website', "https://a.example/\n<script>", null],
    ['unknown', 'x', null],
]);

it('gives every type a safe link and accepts that link back', function () {
    foreach (['orcid' => '0000-0002-1825-0097', 'scopus' => '7004212771', 'researcherid' => 'A-1234-2010', 'google_scholar' => 'AbC_12-xYz90',
        'researchgate' => 'Maya', 'academia' => 'uni.academia.edu/Maya', 'vidwan' => '12345', 'linkedin' => 'maya', 'github' => 'maya', 'x' => 'maya',
        'bluesky' => 'maya.example', 'youtube' => 'Maya', 'facebook' => 'maya.example', 'instagram' => 'maya', 'website' => 'https://maya.example'] as $type => $value) {
        $url = IdentifierTypes::person()->url($type, $value);
        expect($url)->toStartWith('https://')->and(IdentifierTypes::person()->normalise($type, $url))->toBe($value);
        $covered[] = $type;
    }
    expect($covered)->toEqualCanonicalizing(array_keys(IdentifierTypes::person()->labels()));
});

it('asks for a linked account in the checklist, until there is one', function () {
    $checklist = fn () => collect(app(ProfileCompleteness::class)->checklist($this->profile));
    expect($checklist()->sum('weight'))->toBe(100)->and($checklist()->firstWhere('key', 'links')['done'])->toBeFalse();
    $before = app(ProfileCompleteness::class)->refresh($this->profile);

    $this->actingAs($this->user)->get('/app/profile/panel/links')->assertInertia(fn ($p) => $p->where('section.quick.type.0', 'google_scholar')
        ->where('section.quick.type', fn ($types) => collect($types)->every(fn ($t) => IdentifierTypes::person()->has($t))));
    ($this->add)(['type' => 'google_scholar', 'value' => 'https://scholar.google.com/citations?user=AbC_12-xYz90'])->assertSessionHasNoErrors();

    expect($checklist()->firstWhere('key', 'links')['done'])->toBeTrue()->and($this->profile->fresh()->completeness_score)->toBe($before + 10);
});

it('shows a link as self-reported, never as verified', function () {
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1825-0097'])->assertSessionHasNoErrors();

    expect(ProfileLink::query()->sole()->status)->toBe('self_reported');
    auth()->logout();
    $this->get('/profile/'.$this->profile->username)->assertOk()
        ->assertSee('href="https://orcid.org/0000-0002-1825-0097"', false)->assertSee('ORCID-iD_icon-unauthenticated.png')
        ->assertSee('No item on this page has been checked yet.');
});

it('refuses duplicates, a second ORCID iD and a wrong check digit', function () {
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1825-0097'])->assertSessionHasNoErrors();
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1694-233X'])->assertSessionHasErrors(['value' => 'You can add only one ORCID iD. Edit or remove the one you have.']);
    ($this->add)(['type' => 'github', 'value' => 'maya'])->assertSessionHasNoErrors();
    ($this->add)(['type' => 'github', 'value' => 'https://github.com/Maya'])->assertSessionHasErrors(['value' => 'You have already added this one.']);
    ($this->add)(['type' => 'scopus', 'value' => '12'])->assertSessionHasErrors('value');
    ($this->add)(['type' => 'scopus', 'value' => ''])->assertSessionHasErrors(['value' => 'The ID or address field is required.']);

    // Saving an entry again without changes is not a duplicate of itself.
    $link = ProfileLink::query()->where('type', 'orcid')->sole();
    $this->put('/app/profile/links/'.$link->ulid, ['type' => 'orcid', 'value' => $link->value, 'visibility' => 'members'])->assertSessionHasNoErrors();
    expect(ProfileLink::query()->count())->toBe(2);
});

it('lets two members state the same self-reported ID', function () {
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1825-0097'])->assertSessionHasNoErrors();
    $this->actingAs(member())->post('/app/profile/links', ['type' => 'orcid', 'value' => '0000-0002-1825-0097', 'visibility' => 'public'])->assertSessionHasNoErrors();
});

it('applies the stricter of the link and section setting', function () {
    ($this->add)(['type' => 'github', 'value' => 'open-link']);
    ($this->add)(['type' => 'x', 'value' => 'members_link', 'visibility' => 'members']);
    ($this->add)(['type' => 'website', 'value' => 'https://private.example', 'visibility' => 'private']);
    $url = '/profile/'.$this->profile->username;

    $this->get($url)->assertSee('private.example');                                     // the owner
    $this->actingAs(member())->get($url)->assertSee('members_link')->assertDontSee('private.example');
    auth()->logout();
    $this->get($url)->assertSee('open-link')->assertDontSee('members_link')->assertDontSee('private.example');

    $this->profile->sectionVisibility()->create(['section' => 'links', 'visibility' => 'private']);
    $this->get($url)->assertDontSee('open-link');
});

it('tells the member who can see each link', function () {
    ($this->add)(['type' => 'github', 'value' => 'maya', 'visibility' => 'members']);

    $this->get('/app/profile/panel/links')->assertInertia(fn ($page) => $page
        ->where('section.items.0.summary.subtitle', 'maya')->where('section.items.0.summary.meta', 'Members only'));
    $this->get('/profile/'.$this->profile->username)->assertDontSee('Members only');
});

it('drops an earlier check when the member changes the identifier', function () {
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1825-0097']);
    $link = ProfileLink::query()->sole();
    DB::table('linked_identifiers')->where('id', $link->id)->update(['status' => 'verified', 'verified_at' => now(), 'exclusive_key' => 'orcid:0000-0002-1825-0097']);

    $this->put('/app/profile/links/'.$link->ulid, ['type' => 'orcid', 'value' => '0000-0002-1694-233X', 'visibility' => 'public'])->assertSessionHasNoErrors();

    $row = DB::table('linked_identifiers')->first();
    expect($row->status)->toBe('self_reported')->and($row->exclusive_key)->toBeNull()->and($row->verified_at)->toBeNull();
});

it('exports and deletes them with the account data', function () {
    ($this->add)(['type' => 'github', 'value' => 'maya']);
    $data = app(ProfilesPersonalData::class);

    expect($data->export($this->user->id)['sections']['links'][0])->toMatchArray(['type' => 'github', 'value' => 'maya'])->not->toHaveKeys(['value_hash', 'exclusive_key']);
    $data->anonymise($this->user->id);
    expect(ProfileLink::query()->count())->toBe(0);
});

it('moves every old link and can go back', function () {
    // MySQL commits when a table changes, so the next test must start from a fresh database.
    if (DB::getDriverName() === 'mysql') {
        RefreshDatabaseState::$migrated = false;
    }

    $migration = require base_path('modules/Profiles/Database/Migrations/2026_12_27_000100_move_profile_links_to_linked_identifiers.php');
    $migration->down();
    $old = fn (string $type, string $url, ?string $label = null) => DB::table('profile_links')->insert(['ulid' => (string) Str::ulid(), 'user_id' => $this->user->id, 'type' => $type, 'url' => $url, 'label' => $label]);
    $old('orcid', 'https://orcid.org/0000-0002-1825-0097');
    $old('orcid', 'https://orcid.org/0000-0002-1694-233X');
    $old('google_scholar', 'https://scholar.google.com/some-old-form');
    $old('other', 'https://lab.example/maya', 'My lab');

    $migration->up();

    expect(DB::table('linked_identifiers')->orderBy('id')->get()->map(fn ($l) => [$l->type, $l->value, $l->label])->all())->toBe([
        ['orcid', '0000-0002-1825-0097', null],
        ['website', 'https://orcid.org/0000-0002-1694-233X', 'ORCID iD'],
        ['website', 'https://scholar.google.com/some-old-form', 'Google Scholar'],
        ['website', 'https://lab.example/maya', 'My lab'],
    ]);

    $migration->down();
    expect(DB::table('profile_links')->count())->toBe(4)->and(DB::table('profile_links')->value('url'))->toBe('https://orcid.org/0000-0002-1825-0097');
    $migration->up();
});

it('has an icon or letters for every link, role and section of the profile', function () {
    foreach (array_keys(IdentifierTypes::person()->labels()) as $type) {
        $icon = ProfileIcons::link($type);
        expect($icon['name'] ?? $icon['letters'])->not->toBeEmpty()->and($type === 'website' || $icon['name'] !== 'link')->toBeTrue();
        $names[] = $icon['name'];
    }
    foreach (RoleGroup::cases() as $group) {
        $names[] = ProfileIcons::role($group);
    }
    foreach (array_keys(ProfileSections::SECTIONS) as $section) {
        $names[] = ProfileIcons::section($section);
    }
    foreach (array_unique(array_filter($names)) as $name) {
        expect(Blade::render('<x-icon name="'.$name.'" />'))->toContain('<path');
    }
});

it('shows links with their site name, and an unproven ORCID iD with its own icon', function () {
    ($this->add)(['type' => 'linkedin', 'value' => 'https://www.linkedin.com/in/maya-example']);
    ($this->add)(['type' => 'orcid', 'value' => '0000-0002-1825-0097']);

    $this->get('/profile/'.$this->profile->username)->assertOk()
        ->assertSee('href="https://www.linkedin.com/in/maya-example"', false)->assertSeeText('linkedin.com')
        ->assertDontSeeText('(unauthenticated)')->assertSee('ORCID-iD_icon-unauthenticated.png')->assertDontSee('ORCID-iD_icon-vector.svg')
        ->assertDontSeeText('https://orcid.org/');
});
