<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Profiles\Actions\OrcidConnection;

/** One entry in the form of ORCID's public API v3.0. */
function orcidEntry(string $kind, ?string $title, string $organization, array $from = [], array $to = [], ?string $ror = null, ?string $department = null): array
{
    $date = fn (array $d) => $d === [] ? null : ['year' => ['value' => $d[0]], 'month' => isset($d[1]) ? ['value' => $d[1]] : null, 'day' => null];

    return ['summaries' => [["{$kind}-summary" => [
        'role-title' => $title, 'department-name' => $department, 'start-date' => $date($from), 'end-date' => $date($to),
        'organization' => ['name' => $organization, 'address' => ['city' => 'Leeds', 'country' => 'GB'],
            'disambiguated-organization' => $ror ? ['disambiguated-organization-identifier' => $ror, 'disambiguation-source' => 'ROR'] : null],
    ]]]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    config(['integrations.orcid' => ['environment' => 'sandbox', 'client_id' => 'APP-TEST', 'client_secret' => 'test-secret', 'terms_reviewed_on' => '2027-01-01']]);
    settings()->set(['features.orcid' => true]);
    $this->user = member([], ['bio' => null, 'country_code' => null]);
    $this->answer = fn (array $activities, array $person = []) => Http::fake(['pub.sandbox.orcid.org/v3.0/0000-0002-1825-0097/record' => Http::response([
        'person' => $person, 'activities-summary' => array_map(fn (array $groups) => ['affiliation-group' => $groups], $activities),
    ])]);
    $this->connect = fn () => app(OrcidConnection::class)->connect($this->user, '0000-0002-1825-0097');
});

it('suggests what the record shows to everyone, and saves nothing by itself', function () {
    rorTestRecord('https://ror.org/00000aa11', ['name' => 'University of Leeds']);
    ($this->connect)();
    ($this->answer)([
        'employments' => [
            orcidEntry('employment', 'Reader', 'Leeds University', ['2019', '09'], [], 'https://ror.org/00000aa11', 'Geography'),
            orcidEntry('employment', 'Research Fellow', 'Test Institute', ['2015'], ['2019', '08'], 'https://ror.org/99999zz99'),
            orcidEntry('employment', null, 'Harbour Lab', ['2012', '01'], ['2014', '01']),
        ],
        'educations' => [orcidEntry('education', 'PhD', 'University of Leeds', ['2011'], ['2015'], null, 'Hydrology')],
        'distinctions' => [orcidEntry('distinction', 'Young Scientist Award', 'Test Society', ['2017'])],
        'memberships' => [orcidEntry('membership', 'Fellow', 'Test Society', ['2018'])],
    ], [
        'biography' => ['content' => 'I study rivers.'], 'addresses' => ['address' => [['country' => ['value' => 'GB']]]],
        'keywords' => ['keyword' => [['content' => 'floods'], ['content' => 'rivers']]],
        'researcher-urls' => ['researcher-url' => [['url' => ['value' => 'https://github.com/amina']]]],
    ]);

    $this->actingAs($this->user)->get('/app/profile/import')->assertOk()->assertInertia(fn ($p) => $p->where('orcid', '0000-0002-1825-0097')->where('found', null));
    $found = $this->post('/app/profile/import/orcid')->assertOk()->inertiaProps('found');

    expect($found['basics'])->toBe(['bio' => 'I study rivers.', 'country_code' => 'GB'])->and($found['interests'])->toBe(['floods', 'rivers'])
        ->and(array_column($found['items'], 'section'))->toBe(['affiliations', 'experience', 'experience', 'qualifications', 'awards', 'memberships', 'links'])
        ->and($found['items'][0]['data'])->toMatchArray(['position_title' => 'Reader', 'department' => 'Geography', 'start_date' => '2019-09', 'is_current' => true])
        // Linked by the ROR ID in the record. An ID we do not know is dropped, and the name stays.
        ->and($found['items'][0]['data']['organization']['ror_id'])->toBe('https://ror.org/00000aa11')
        ->and($found['items'][1]['data']['organization'])->toBe(['ulid' => null, 'ror_id' => null, 'name' => 'Test Institute'])
        ->and($found['items'][1]['note'])->toContain('January')
        ->and($found['items'][2]['incomplete'])->toBeTrue()
        ->and($found['items'][3]['data'])->toMatchArray(['degree_level' => 'doctorate', 'field_of_study' => 'Hydrology', 'start_year' => 2011, 'end_year' => 2015])
        ->and(DB::table('professional_experiences')->count())->toBe(0);

    // What was suggested can be saved as it is.
    $this->post('/app/profile/import/save', ['items' => array_filter($found['items'], fn (array $i) => ! isset($i['incomplete']))])->assertSessionHasNoErrors();
    expect(DB::table('professional_memberships')->where('user_id', $this->user->id)->value('body_name'))->toBe('Test Society');
});

it('works only with an iD that the member proved, and only while ORCID is on', function () {
    Http::fake();
    $this->actingAs($this->user)->post('/app/profile/links', ['type' => 'orcid', 'value' => '0000-0002-1825-0097', 'visibility' => 'public'])->assertSessionHasNoErrors();
    $this->get('/app/profile/import')->assertInertia(fn ($p) => $p->where('orcid', null));
    $this->post('/app/profile/import/orcid')->assertSessionHasErrors('orcid');

    ($this->connect)();
    settings()->set(['features.orcid' => false]);
    $this->post('/app/profile/import/orcid')->assertSessionHasErrors('orcid');
    Http::assertNothingSent();
});

it('says so when ORCID does not answer or shows nothing', function () {
    ($this->connect)();
    Http::fake(['pub.sandbox.orcid.org/*' => Http::sequence([Http::response('', 503), Http::response(['person' => ['biography' => null], 'activities-summary' => []])])]);
    $this->actingAs($this->user)->post('/app/profile/import/orcid')->assertSessionHasErrors(['orcid' => 'ORCID did not answer. Please try again in a few minutes.']);
    $this->post('/app/profile/import/orcid')->assertSessionHasErrors('orcid');
});

it('says so when ORCID cannot be reached', function () {
    ($this->connect)();
    Http::fake(fn () => throw new ConnectionException('down'));
    $this->actingAs($this->user)->post('/app/profile/import/orcid')->assertSessionHasErrors('orcid');
});
