<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Publications\Jobs\FetchSubjects;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Models\PublicationReport;
use Modules\Publications\Services\PublicationsPersonalData;
use Modules\Verification\Models\VerificationRequest;

beforeEach(function () {
    Http::preventStrayRequests(); // no registry is ever asked
    $this->member = member();
    profileOf($this->member)->update(['visibility' => 'public']);
    $this->data = [
        'type' => 'thesis', 'title' => 'On quiet libraries', 'role' => 'author', 'authors' => ['Ben Sample', 'Ada Example'], 'author' => 1,
        'container' => 'Example University', 'year' => 1998, 'url' => 'https://library.example.edu/item/7',
    ];
    $this->add = fn (array $changes = [], ?User $by = null) => $this->actingAs($by ?? $this->member)->post('/app/publications/manual', $changes + $this->data);
    $this->own = function (array $changes = []): PublicationClaim {
        ($this->add)($changes)->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');

        return PublicationClaim::query()->latest('id')->firstOrFail();
    };
    $this->ask = function (PublicationClaim $claim): VerificationRequest {
        $this->actingAs($this->member)->post('/app/verification', ['claim_type' => 'authorship', 'target' => $claim->ulid, 'statement' => 'The library catalogue at https://example.edu lists it.'])->assertSessionHasNoErrors();

        return VerificationRequest::query()->latest('id')->firstOrFail();
    };
    $this->approve = fn (VerificationRequest $request) => $this->actingAs(staff('verification_officer'))->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Author of this publication']);
    $this->page = fn () => tap($this, fn () => auth()->logout())->get(Publication::query()->latest('id')->firstOrFail()->publicUrl());
});

it('adds a publication without a DOI, says who typed it and creates nobody', function () {
    Queue::fake();
    [$users, $profiles] = [User::query()->count(), IndividualProfile::query()->count()];
    $claim = ($this->own)();

    expect($claim->author->name)->toBe('Ada Example')->and($claim->status)->toBe('self_reported')
        ->and($claim->publication)->doi->toBeNull()->source->toBe('member')->year->toBe(1998)
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe([$users, $profiles]);
    Queue::assertNotPushed(FetchSubjects::class);

    ($this->page)()->assertOk()->assertSee('On quiet libraries')->assertSee('Typed by the member who lists it')->assertSee('Self-reported')->assertDontSee('doi.org')
        ->assertSee('href="https://library.example.edu/item/7" rel="noopener nofollow ugc"', false)->assertViewHas('robots', 'noindex,follow');
    $this->get('/profile/'.profileOf($this->member)->username)->assertSee('On quiet libraries')->assertSee('Details typed by the member');
});

it('works without a web address', function () {
    ($this->own)(['url' => null]);
    ($this->page)()->assertOk()->assertDontSee('Open the link');
});

it('refuses wrong input', function (array $changes, string $field) {
    ($this->add)($changes)->assertSessionHasErrors($field);
    expect(Publication::query()->count())->toBe(0);
})->with([
    'a DOI as the address' => [['url' => 'https://doi.org/10.5555/test.1'], 'url'],
    'a DOI as the title' => [['title' => '10.5555/test.1'], 'title'],
    'an unsafe address' => [['url' => 'javascript:alert(1)'], 'url'],
    'an unknown type' => [['type' => 'poem'], 'type'],
    'no year' => [['year' => null], 'year'],
    'a far future year' => [['year' => 3000], 'year'],
    'no names' => [['authors' => []], 'authors'],
    'the same name twice' => [['authors' => ['Ada Example', 'Ada Example']], 'authors.0'],
    'a choice outside the list' => [['author' => 2], 'author'],
    'no choice' => [['author' => null], 'author'],
]);

it('refuses the same entry twice, but every member has their own', function () {
    ($this->own)();
    ($this->add)()->assertSessionHasErrors('title');

    ($this->add)([], member())->assertSessionHasNoErrors();
    expect(Publication::query()->count())->toBe(2);
});

it('lets only the owner edit, and only typed records', function () {
    $claim = ($this->own)();
    $this->actingAs($this->member)->get("/app/profile/publications/{$claim->ulid}/edit")->assertInertia(fn (AssertableInertia $p) => $p->component('App/Publications/Manual')
        ->where('values.authors', ['Ben Sample', 'Ada Example'])->where('values.author', 1)->where('values.year', 1998));
    $this->actingAs(member())->get("/app/profile/publications/{$claim->ulid}/edit")->assertNotFound();
    $this->actingAs(member())->put("/app/publications/{$claim->ulid}", $this->data)->assertNotFound();

    $this->actingAs($this->member)->put("/app/publications/{$claim->ulid}", ['title' => 'On loud libraries', 'authors' => ['Ada Example'], 'author' => 0] + $this->data)->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');
    expect($claim->refresh()->author->name)->toBe('Ada Example')->and($claim->publication->title)->toBe('On loud libraries')->and($claim->publication->authors()->count())->toBe(1);

    $claim->publication->forceFill(['doi' => '10.5555/from.registry'])->save();
    $this->actingAs($this->member)->put("/app/publications/{$claim->ulid}", $this->data)->assertNotFound();
});

it('ends an open check when the details change, and is fixed once confirmed', function () {
    $claim = ($this->own)();
    $request = ($this->ask)($claim);
    $this->actingAs($this->member)->put("/app/publications/{$claim->ulid}", ['title' => 'Another title'] + $this->data)->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');
    expect($request->refresh()->status->isOpen())->toBeFalse();
    ($this->approve)($request);
    expect($claim->refresh()->status)->toBe('self_reported');

    ($this->approve)(($this->ask)($claim))->assertSessionHasNoErrors();
    expect($claim->refresh()->status)->toBe('confirmed');
    $this->actingAs($this->member)->put("/app/publications/{$claim->ulid}", $this->data)->assertSessionHasErrors('title');
    expect($claim->publication()->sole()->title)->toBe('Another title');
});

it('lets staff hide wrong details, and the member correct them', function () {
    Notification::fake();
    $claim = ($this->own)();
    $publication = $claim->publication;
    $this->actingAs(member())->post("/app/publications/{$publication->short_id}/report", ['kind' => 'details', 'message' => 'This thesis does not exist.'])->assertSessionHasNoErrors();
    $report = PublicationReport::query()->sole();
    $moderator = staff('content_moderator');

    $this->actingAs($moderator)->get('/admin/publications')->assertInertia(fn (AssertableInertia $p) => $p->where('reports.data.0.source', null)->where('reports.data.0.link', $publication->url));
    $this->actingAs($moderator)->post("/admin/publications/reports/{$report->ulid}/refresh")->assertSessionHasErrors();
    $this->actingAs($moderator)->post("/admin/publications/reports/{$report->ulid}/hide", ['note' => 'The library does not have it.'])->assertSessionHasNoErrors();
    expect($claim->refresh()->status)->toBe('rejected')->and($report->refresh()->status)->toBe('resolved');
    ($this->page)()->assertNotFound();

    $this->actingAs($this->member)->put("/app/publications/{$claim->ulid}", ['title' => 'The right title'] + $this->data)->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');
    expect($claim->refresh()->status)->toBe('rejected'); // only a staff check shows it again
});

it('exports what the member typed and removes it with the account', function () {
    ($this->own)();
    $data = app(PublicationsPersonalData::class);
    expect($data->export($this->member->id)['publications'][0])->doi->toBeNull()->typed_by_you->toMatchArray(['year' => 1998, 'authors' => ['Ben Sample', 'Ada Example']]);

    $data->anonymise($this->member->id);
    expect(Publication::query()->count())->toBe(0);
});

it('saves a publication whose title has very long words, with an address that fits', function () {
    $title = trim(str_repeat('Electroencephalographically ', 12));
    ($this->add)(['title' => $title])->assertSessionHasNoErrors();

    $publication = Publication::query()->where('title', $title)->sole();
    expect(strlen($publication->slug))->toBeLessThanOrEqual(100)
        ->and($publication->slug)->toBe('electroencephalographically-electroencephalographically-electroencephalographically');
    $this->get($publication->publicUrl())->assertOk();

    expect(Publication::slugFor(str_repeat('a', 300)))->toBe(str_repeat('a', 100))
        ->and(Publication::slugFor(str_repeat('a', 100).' next'))->toBe(str_repeat('a', 100))
        ->and(Publication::slugFor('A short title'))->toBe('a-short-title');
});
