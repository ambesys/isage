<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Publications\Models\Publication;
use Modules\Publications\Services\PublicationsPersonalData;

const SUGGESTION_ORCID = '0000-0002-1825-0097';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->member = member();
    LinkedIdentifier::query()->create(['user_id' => $this->member->id, 'type' => 'orcid', 'value' => SUGGESTION_ORCID, 'status' => 'self_reported', 'visibility' => 'private', 'source' => 'member']);
    $this->fake = fn (int $total = 2) => Http::fake([
        'api.crossref.org/*' => Http::response(['message' => ['DOI' => '10.5555/one', 'type' => 'journal-article', 'title' => ['Work one'], 'issued' => ['date-parts' => [[2024]]], 'author' => [['given' => 'Ada', 'family' => 'Example']]]]),
        'api.openalex.org/works/doi*' => Http::response(['topics' => [['id' => 'https://openalex.org/T13976'], ['id' => 'https://openalex.org/T999999']]]),
        'api.openalex.org/works*' => Http::response(['meta' => ['count' => $total], 'results' => [
            ['doi' => 'https://doi.org/10.5555/ONE', 'title' => 'Work <i>one</i>', 'publication_year' => 2024],
            ['doi' => 'https://doi.org/10.5555/two', 'title' => 'Work two', 'publication_year' => 2023],
            ['doi' => null, 'title' => 'No DOI', 'publication_year' => 2020],
        ]]),
    ]);
    $this->look = fn (int $page = 1) => $this->actingAs($this->member)->getJson('/app/publications/suggestions?page='.$page)->assertOk();
    $this->add = fn () => $this->actingAs($this->member)->post('/app/publications', ['doi' => '10.5555/one', 'author' => 0, 'author_name' => 'Ada Example'])->assertSessionHasNoErrors();
});

it('suggests works with the member\'s ORCID iD and stores nothing', function () {
    ($this->fake)();
    $people = [User::query()->count(), IndividualProfile::query()->count()];
    ($this->look)()->assertExactJson(['status' => 'found', 'more' => false, 'works' => [
        ['doi' => '10.5555/one', 'title' => 'Work one', 'year' => 2024], ['doi' => '10.5555/two', 'title' => 'Work two', 'year' => 2023],
    ]]);
    expect(Publication::query()->count())->toBe(0)->and([User::query()->count(), IndividualProfile::query()->count()])->toBe($people);
    Http::assertSent(fn (ClientRequest $r) => str_contains(urldecode($r->url()), 'author.orcid:'.SUGGESTION_ORCID) && ! str_contains(json_encode($r->headers()).$r->url(), $this->member->email));
});

it('needs an ORCID iD and never searches by name', function () {
    Http::fake();
    $this->actingAs(member())->getJson('/app/publications/suggestions')->assertJson(['status' => 'no_orcid']);
    Http::assertNothingSent();
});

it('leaves out what the member lists or said is not theirs', function () {
    ($this->fake)(250);
    ($this->add)();
    $this->post('/app/publications/suggestions/dismiss', ['doi' => 'https://doi.org/10.5555/TWO'])->assertSessionHasNoErrors();
    $this->post('/app/publications/suggestions/dismiss', ['doi' => '10.5555/two'])->assertSessionHasNoErrors();
    $this->post('/app/publications/suggestions/dismiss', ['doi' => 'nonsense'])->assertSessionHasErrors('doi');
    ($this->look)()->assertExactJson(['status' => 'found', 'more' => true, 'works' => []]);

    $data = app(PublicationsPersonalData::class);
    expect($data->export($this->member->id)['not_mine'])->toBe(['10.5555/two']);
    $data->anonymise($this->member->id);
    expect(DB::table('publication_dismissals')->count())->toBe(0);
});

it('forgets "not mine" when the member adds the work after all', function () {
    ($this->fake)();
    $this->actingAs($this->member)->post('/app/publications/suggestions/dismiss', ['doi' => '10.5555/one']);
    ($this->add)();
    expect(DB::table('publication_dismissals')->count())->toBe(0);
});

it('says so when OpenAlex cannot answer', function () {
    Http::fake(['*' => Http::response('', 503)]);
    ($this->look)()->assertExactJson(['status' => 'unavailable']);
});

it('stops before the free daily amount is used up', function () {
    ($this->fake)();
    config(['integrations.openalex.per_day' => 1]);
    ($this->look)()->assertJson(['status' => 'found']);
    ($this->look)()->assertJson(['status' => 'found']); // from the cache
    ($this->look)(2)->assertJson(['status' => 'unavailable']);
});

it('adds subjects to a publication and offers them for the profile', function () {
    ($this->fake)();
    ($this->add)();
    expect(Publication::query()->sole()->subjects->pluck('source_record_id')->all())->toBe(['T13976']);
    $this->get(Publication::query()->sole()->publicUrl())->assertSee('Web visibility and informetrics')->assertSee('Computer Science › Information Systems');
    $this->get('/app/profile/panel/subjects')->assertInertia(fn (AssertableInertia $p) => $p->where('suggestedSubjects.0.name', 'Information Systems')->has('subjects', 0));
});

it('adds the publication even when OpenAlex is down', function () {
    Http::fake(['api.crossref.org/*' => Http::response(['message' => ['DOI' => '10.5555/one', 'type' => 'journal-article', 'title' => ['Work one'], 'author' => [['given' => 'Ada', 'family' => 'Example']]]]), 'api.openalex.org/*' => Http::response('', 500)]);
    ($this->add)();
    expect(Publication::query()->sole()->subjects)->toBeEmpty();
});
