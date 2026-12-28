<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->ada = issuedMember([], ['headline' => 'Glaciers']);
    $this->org = organization(['official_name' => 'Glaciers University', 'slug' => 'glaciers-university']);
    $this->actingAs($this->ada)->post('/app/publications/manual', ['type' => 'thesis', 'title' => 'Moving glaciers', 'role' => 'author', 'authors' => ['Ada Lovelace'], 'author' => 0, 'container' => 'Example University', 'year' => 1998])->assertRedirect('/app/profile/publications');
    auth()->logout();
    $this->search = function (string $query, ?User $as = null) {
        commitForSearch();
        $as ? $this->actingAs($as) : auth()->logout();

        return $this->get('/search?'.$query)->assertOk();
    };
});

it('finds people, organizations and publications with one text', function () {
    ($this->search)('q=glaciers')->assertSee(profileOf($this->ada)->publicUrl())->assertSee('/organization/glaciers-university', false)->assertSee('Moving glaciers')
        ->assertSeeInOrder(['All', '(3)', 'People', '(1)', 'Organizations', '(1)', 'Publications', '(1)'])->assertSee('noindex')->assertSee('Some members can be found only');
    ($this->search)('q=glaciers&type=publications')->assertSee('Moving glaciers')->assertDontSee('/organization/glaciers-university', false)->assertDontSee(profileOf($this->ada)->publicUrl());
    ($this->search)('q=glaciers&type=nonsense')->assertSee('Moving glaciers')->assertSee('/organization/glaciers-university', false);
    ($this->search)('q=glaciers&type=people&page=9')->assertSee('This page is empty');
});

it('says so when nothing is found, and escapes the text', function () {
    ($this->search)('q=%3Cscript%3Ezzqq')->assertSee('Nothing found for')->assertDontSee('<script>zzqq', false);
    ($this->search)('q=moving&type=people')->assertSee('Nothing found for')->assertSee('See the other results');
});

it('follows privacy settings', function () {
    $reader = issuedMember();
    profileOf($this->ada)->update(['visibility' => 'members']);
    $this->actingAs($this->ada)->put('/app/profile/visibility', ['sections' => ['publications' => 'members']])->assertSessionHasNoErrors()->assertRedirect();
    ($this->search)('q=glaciers')->assertDontSee(profileOf($this->ada)->publicUrl())->assertDontSee('Moving glaciers');
    ($this->search)('q=glaciers', $reader)->assertSee(profileOf($this->ada)->publicUrl())->assertSee('Moving glaciers');
});

it('sends an ID to the verification page and never answers it', function () {
    $id = membershipOf($this->ada)->public_id;
    ($this->search)('q='.$id)->assertSee("/verify/{$id}", false)->assertSee('(0)')->assertDontSee(profileOf($this->ada)->publicUrl());
});

it('offers the box on every page and the directories without a text', function () {
    $this->get('/search')->assertOk()->assertSee('Or browse')->assertSee('/journals', false)->assertDontSee('id="top-q"', false);
    $this->get('/')->assertSee('id="home-q"', false)->assertSee('popovertarget="site-search"', false)->assertSee('id="top-q"', false);
    $this->get('/about')->assertSee('popovertarget="site-search"', false)->assertSee('id="top-q"', false);
    $this->get('/search?q[]=a')->assertOk()->assertSee('Or browse');
});
