<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Blocks;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileSectionVisibility;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Services\PublicationMembers;
use Modules\Shared\Enums\Visibility;

beforeEach(function () {
    $this->person = fn (string $name): User => tap(issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null, 'visibility' => 'public']),
        fn (User $u) => $u->preferences->update(['indexing_opt_in' => true, 'open_to_review' => true]))->fresh();
    [$this->ada, $this->ben, $this->cem] = array_map($this->person, ['Adabel', 'Benedikt', 'Cemile']);
    $this->address = fn (User $user) => '/app/network/block/'.profileOf($user)->username;
    $this->block = fn (User $by, User $whom) => $this->actingAs($by)->post(($this->address)($whom));
    $this->show = fn (User $user, string $section) => ProfileSectionVisibility::set(profileOf($user)->id, $section, Visibility::Public);
});

it('asks first, then blocks and lists the member', function () {
    $this->actingAs($this->ada)->get(profileOf($this->ben)->publicUrl())->assertOk()->assertSee('Block this member');
    $this->get(($this->address)($this->ben))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Network/Block')->where('name', 'Benedikt'));
    expect(DB::table('blocks')->count())->toBe(0);

    $this->post(($this->address)($this->ben))->assertRedirect('/app/settings/privacy#blocked')->assertSessionHas('success');
    $this->post(($this->address)($this->ben))->assertRedirect('/app/settings/privacy#blocked');
    $this->get(($this->address)($this->ben))->assertRedirect('/app/settings/privacy#blocked');
    expect(DB::table('blocks')->count())->toBe(1);
    $this->get('/app/settings/privacy')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Settings/Privacy')->has('blocked', 1)->where('blocked.0.name', 'Benedikt'));
});

it('hides both profiles from each other, but not from anyone else', function () {
    ($this->block)($this->ada, $this->ben);
    [$ada, $ben] = [profileOf($this->ada)->publicUrl(), profileOf($this->ben)->publicUrl()];

    $this->actingAs($this->ada)->get($ben)->assertNotFound();
    $this->get($ada)->assertOk();
    $this->actingAs($this->ben)->get($ada)->assertNotFound();
    $this->get($ben)->assertOk();
    $this->actingAs($this->cem)->get($ada)->assertOk();
    auth()->logout();
    $this->get($ada)->assertOk()->assertDontSee('Block this member');
});

it('hides them from each other in every list of members', function () {
    $org = organization(['official_name' => 'Block University', 'slug' => 'block-university']);
    $dora = ($this->person)('Dorothea');
    foreach ([$this->ada, $this->ben, $this->cem, $dora] as $user) {
        $work = new OrganizationAffiliation(['position_title' => 'Fellow', 'organization_id' => $org->id, 'is_current' => true]);
        $work->user_id = $user->id;
        $work->save();
        ($this->show)($user, 'affiliations');
        ($this->show)($user, 'roles');
    }
    $this->artisan('search:rebuild')->assertSuccessful();
    ($this->block)($this->ada, $this->ben);
    commitForSearch();

    foreach (['/educators', '/experts', '/organization/block-university', '/organization/block-university/people'] as $page) {
        $this->actingAs($this->cem)->get($page)->assertOk()->assertSee('Adabel')->assertSee('Benedikt');
        $this->actingAs($this->ada)->get($page)->assertOk()->assertDontSee('Benedikt')->assertSee('Cemile');
        $this->actingAs($this->ben)->get($page)->assertOk()->assertDontSee('Adabel')->assertSee('Cemile');
    }
    $this->actingAs($this->ben)->get('/search?q=adabel&type=people')->assertOk()->assertDontSee(profileOf($this->ada)->publicUrl());
    $this->actingAs($this->cem)->get('/search?q=adabel&type=people')->assertOk()->assertSee(profileOf($this->ada)->publicUrl());

    // Cemile's page shows neither of them to the other. Adabel's page shows Benedikt to nobody.
    $related = fn (User $whose) => collect($this->get(profileOf($whose)->publicUrl())->assertOk()->viewData('related'))->pluck('name')->sort()->values()->all();
    $this->actingAs($this->ada);
    expect($related($this->cem))->toBe(['Dorothea']); // not herself either
    $this->actingAs($this->cem);
    expect($related($this->ada))->toBe(['Dorothea']);
    $this->actingAs($dora);
    expect($related($this->cem))->toBe(['Adabel', 'Benedikt'])->and($related($this->ada))->toBe(['Cemile']);
});

it('hides them on publication pages and as co-authors', function () {
    $work = Publication::query()->create(['slug' => 'work', 'doi' => '10.5555/a', 'source' => 'Crossref', 'type' => 'journal_article', 'title' => 'Shared work', 'role' => 'author', 'synced_at' => now()]);
    foreach ([$this->ada, $this->ben] as $i => $user) {
        $author = $work->authors()->create(['position' => $i, 'name' => "Author {$i}"]);
        PublicationClaim::query()->create(['publication_id' => $work->id, 'publication_author_id' => $author->id, 'user_id' => $user->id])->forceFill(['status' => 'confirmed'])->save();
        ($this->show)($user, 'publications');
    }
    ($this->block)($this->ada, $this->ben);

    $names = fn (?User $viewer) => app(PublicationMembers::class)->visibleTo($work, $viewer)->map(fn ($c) => $c->profile->display_name)->sort()->values()->all();
    expect($names($this->ada))->toBe(['Adabel'])->and($names($this->ben))->toBe(['Benedikt'])->and($names($this->cem))->toBe(['Adabel', 'Benedikt']);
    $this->actingAs($this->cem);
    expect($this->get(profileOf($this->ada)->publicUrl())->assertOk()->viewData('related'))->toBe([]);
});

it('lets only the member who blocked undo it', function () {
    ($this->block)($this->ada, $this->ben);
    $this->actingAs($this->ben)->get('/app/settings/privacy')->assertInertia(fn (AssertableInertia $p) => $p->has('blocked', 0));
    $this->delete('/app/network/blocked/'.$this->ada->ulid)->assertNotFound();
    // The blocked member learns nothing from the block form either.
    $this->get(($this->address)($this->ada))->assertNotFound();
    $this->post(($this->address)($this->ada))->assertNotFound();
    expect(DB::table('blocks')->count())->toBe(1);

    $this->actingAs($this->ada)->delete('/app/network/blocked/'.$this->ben->ulid)->assertRedirect('/app/settings/privacy#blocked');
    $this->actingAs($this->ben)->get(profileOf($this->ada)->publicUrl())->assertOk();
});

it('keeps a block when only one of two is removed', function () {
    $blocks = app(Blocks::class);
    $blocks->block($this->ada->id, $this->ben->id);
    $blocks->block($this->ben->id, $this->ada->id);
    expect($blocks->hiddenFrom($this->ada->id))->toBe([$this->ben->id]);
    $blocks->unblock($this->ada->id, $this->ben->id);
    expect($blocks->hiddenFrom($this->ada->id))->toBe([$this->ben->id]);
});

it('refuses yourself, hidden profiles and visitors', function () {
    ($this->block)($this->ada, $this->ada)->assertNotFound();
    profileOf($this->ben)->update(['visibility' => 'private']);
    ($this->block)($this->ada, $this->ben)->assertNotFound();
    $this->post('/app/network/block/nobody-here')->assertNotFound();
    auth()->logout();
    $this->post(($this->address)($this->cem))->assertRedirect('/login');
    expect(DB::table('blocks')->count())->toBe(0);
});

it('exports only the own blocks and removes both directions with the account', function () {
    ($this->block)($this->ada, $this->ben);
    ($this->block)($this->cem, $this->ada);
    $data = app(NetworkingPersonalData::class);
    expect(array_column($data->export($this->ada->id)['blocked_members'], 'name'))->toBe(['Benedikt'])
        ->and($data->export($this->ben->id)['blocked_members'])->toBe([]);
    $data->anonymise($this->ada->id);
    expect(DB::table('blocks')->count())->toBe(0);
});
