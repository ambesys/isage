<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Support\Doi;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationAuthor;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Services\PublicationsPersonalData;

const TEST_DOI = '10.5555/test.123';

/** @return array<string, mixed> */
function crossrefWork(array $changes = []): array
{
    return ['message' => $changes + [
        'DOI' => '10.5555/TEST.123', 'type' => 'journal-article', 'title' => ['On <i>testing</i> with p &lt; 0.05'], 'container-title' => ['Journal of Testing'],
        'publisher' => 'Test Press', 'volume' => '9', 'issue' => '12', 'page' => '1-9', 'issued' => ['date-parts' => [[2024, 3]]], 'language' => 'en',
        'abstract' => 'A secret abstract', 'license' => [['URL' => 'http://creativecommons.org/licenses/by/4.0/', 'start' => ['timestamp' => 0]]],
        'author' => [['given' => 'Ada', 'family' => 'Example', 'ORCID' => 'http://orcid.org/0000-0002-1825-0097'], ['given' => 'Ben', 'family' => 'Sample']],
    ]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->member = member();
    $this->fake = fn (array $changes = []) => Http::fake(['api.crossref.org/*' => Http::response(crossrefWork($changes))]);
    $this->add = fn (array $data = [], ?User $by = null): TestResponse => $this->actingAs($by ?? $this->member)->post('/app/publications', $data + ['doi' => TEST_DOI, 'author' => 0, 'author_name' => 'Ada Example']);
    $this->look = fn (string $doi = TEST_DOI): TestResponse => $this->actingAs($this->member)->getJson('/app/publications/lookup?doi='.urlencode($doi))->assertOk();
});

it('reads a DOI the way people paste it', function (string $input, ?string $doi) {
    expect(Doi::normalise($input))->toBe($doi);
})->with([
    ['10.5555/TEST.123', TEST_DOI],
    [' doi: 10.5555/test.123 ', TEST_DOI],
    ['https://doi.org/10.5555/test.123?utm=x', TEST_DOI],
    ['http://dx.doi.org/10.1002/(SICI)1097%3C1::AID%3E3.0.CO;2-T', '10.1002/(sici)1097<1::aid>3.0.co;2-t'],
    ['https://evil.example/10.5555/test', null],
    ['11.5555/test', null],
    ['10.5555/', null],
    ['10.5555/a b', null],
]);

it('shows what the registry has and stores nothing', function () {
    ($this->fake)();

    ($this->look)()->assertJson(['status' => 'found', 'publication' => [
        'doi' => TEST_DOI, 'title' => 'On testing with p < 0.05', 'type' => 'Journal article', 'place' => 'Journal of Testing, 9(12), 1-9', 'year' => 2024, 'license' => 'CC BY 4.0', 'mine' => false,
    ]])->assertJsonCount(2, 'publication.authors')->assertDontSee('secret abstract')->assertDontSee('0000-0002-1825-0097');
    expect(Publication::query()->count())->toBe(0);
    Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/works/10.5555%2Ftest.123') && ! str_contains(json_encode($r->headers()), $this->member->email));
});

it('asks DataCite when Crossref does not know the DOI', function () {
    Http::fake(['api.crossref.org/*' => Http::response('', 404), 'api.datacite.org/*' => Http::response(['data' => ['attributes' => [
        'doi' => TEST_DOI, 'types' => ['resourceTypeGeneral' => 'Dataset'], 'titles' => [['title' => 'Test data']], 'publisher' => 'Test Repository', 'publicationYear' => 2023,
        'dates' => [['date' => '2023-05-06', 'dateType' => 'Issued']], 'creators' => [['name' => 'Example, Ada', 'givenName' => 'Ada', 'familyName' => 'Example']],
        'rightsList' => [['rightsUri' => 'https://creativecommons.org/publicdomain/zero/1.0/legalcode']],
    ]]])]);

    ($this->add)()->assertSessionHasNoErrors();
    expect(Publication::query()->sole())->source->toBe('DataCite')->type->toBe('dataset')->license->toBe('CC0 1.0')
        ->and(Publication::query()->sole()->published_on->toDateString())->toBe('2023-05-06');
});

it('explains why nothing can be added', function (string $doi, array $responses, string $status) {
    Http::fake($responses);
    ($this->look)($doi)->assertJson(['status' => $status]);
    ($this->add)(['doi' => $doi])->assertSessionHasErrors('doi');
    expect(Publication::query()->count())->toBe(0);
})->with([
    'not a DOI' => ['hello', [], 'invalid'],
    'unknown' => [TEST_DOI, fn () => ['*' => Http::response('', 404)], 'not_found'],
    'a journal, not a publication' => [TEST_DOI, fn () => ['api.crossref.org/*' => Http::response(crossrefWork(['type' => 'journal']))], 'not_found'],
    'an answer that makes no sense' => [TEST_DOI, fn () => ['api.crossref.org/*' => Http::response(crossrefWork(['author' => [['given' => ['x'], 'family' => 'y']]])), 'api.datacite.org/*' => Http::response('', 404)], 'unavailable'],
    'Crossref down' => [TEST_DOI, fn () => ['api.crossref.org/*' => Http::response('', 500), 'api.datacite.org/*' => Http::response('', 404)], 'unavailable'],
]);

it('adds a publication as self-reported and creates no person', function () {
    ($this->fake)();
    $people = [User::query()->count(), IndividualProfile::query()->count()];

    ($this->add)()->assertSessionHasNoErrors();

    $claim = PublicationClaim::query()->sole();
    expect($claim->status)->toBe('self_reported')->and($claim->author->name)->toBe('Ada Example')
        ->and(PublicationAuthor::query()->pluck('orcid', 'name')->all())->toBe(['Ada Example' => '0000-0002-1825-0097', 'Ben Sample' => null])
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe($people);

    $this->get('/app/profile/publications')->assertInertia(fn (AssertableInertia $p) => $p->has('publications.data', 1));
    auth()->logout();
    $this->get(profileOf($this->member)->publicUrl())->assertOk()->assertSee('Publications')->assertSee('On testing with p < 0.05')->assertSee('Listed as Ada Example')->assertDontSee('aria-label="Checked: ', false);
});

it('never takes the details from the browser, and needs a name from the list', function (array $data) {
    ($this->fake)();
    ($this->add)($data + ['title' => 'My own title'])->assertSessionHasErrors();
    expect(PublicationClaim::query()->count())->toBe(0)->and(Publication::query()->count())->toBe(0);
})->with([
    'no choice' => [['author' => null]],
    'not in the list' => [['author' => 7]],
    'another name' => [['author_name' => 'Somebody Else']],
]);

it('shares one record between co-authors and refuses it twice', function () {
    ($this->fake)();
    $other = member();
    ($this->add)()->assertSessionHasNoErrors();
    ($this->add)()->assertSessionHasErrors('doi');
    ($this->add)(['author' => 1, 'author_name' => 'Ben Sample'], $other)->assertSessionHasNoErrors();

    expect(Publication::query()->count())->toBe(1)->and(PublicationClaim::query()->count())->toBe(2)->and(PublicationAuthor::query()->count())->toBe(2);
});

it('deletes the record when the last member removes it', function () {
    ($this->fake)();
    $other = member();
    ($this->add)();
    ($this->add)(['author' => 1, 'author_name' => 'Ben Sample'], $other);
    $mine = PublicationClaim::query()->where('user_id', $this->member->id)->sole();

    $this->actingAs($other)->delete("/app/publications/{$mine->ulid}")->assertNotFound();
    $this->actingAs($this->member)->delete("/app/publications/{$mine->ulid}")->assertSessionHasNoErrors();
    expect(Publication::query()->count())->toBe(1);

    app(PublicationsPersonalData::class)->anonymise($other->id);
    expect(Publication::query()->count())->toBe(0)->and(PublicationAuthor::query()->count())->toBe(0);
});

it('has a public page that links to the publisher and is not indexed', function () {
    ($this->fake)(['updated-by' => [['type' => 'retraction', 'DOI' => '10.5555/notice']]]);
    ($this->add)();
    auth()->logout();
    $publication = Publication::query()->sole();

    $this->get($publication->publicUrl())->assertOk()->assertSee('https://doi.org/'.TEST_DOI)->assertSee('Retracted')->assertSee('Ben Sample')
        ->assertSee('noindex')->assertDontSee('secret abstract')->assertSee(profileOf($this->member)->publicUrl());
    $this->get("/publication/{$publication->short_id}-old-title")->assertRedirect($publication->publicUrl());
    $this->get('/publication/doesnotexist-x')->assertNotFound();
});

it('does not reveal a publication that the member keeps private', function () {
    ($this->fake)();
    ($this->add)();
    $this->put('/app/profile/visibility', ['sections' => ['publications' => 'private']])->assertSessionHasNoErrors();
    $url = Publication::query()->sole()->publicUrl();

    $this->get($url)->assertOk();
    $this->actingAs(member())->get($url)->assertNotFound();
    auth()->logout();
    $this->get($url)->assertNotFound();
    $this->get("/publication/{$url}")->assertNotFound();
    $this->get('/publication/'.Publication::query()->sole()->short_id.'-x')->assertNotFound();
    $this->get(profileOf($this->member)->publicUrl())->assertDontSee('On testing');
});

it('escapes what a registry sends', function () {
    ($this->fake)(['title' => ['<script>alert(1)</script> &lt;img src=x onerror=alert(1)&gt;']]);
    ($this->add)()->assertSessionHasNoErrors();
    $this->get(Publication::query()->sole()->publicUrl())->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false);
});

it('exports the publications of a member', function () {
    ($this->fake)();
    ($this->add)();
    expect(app(PublicationsPersonalData::class)->export($this->member->id)['publications'][0])->toMatchArray(['doi' => TEST_DOI, 'listed_as' => 'Ada Example']);
});
