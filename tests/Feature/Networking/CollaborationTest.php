<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Moderation\Models\ContentReport;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;

beforeEach(function () {
    $person = fn (string $name): User => member([], ['display_name' => $name, 'visibility' => 'public']);
    [$this->ada, $this->ben] = array_map($person, ['Adabel', 'Benedikt']);
    $this->admin = staff();
    Notification::fake();
    $this->field = SubjectArea::query()->where('level', SubjectArea::FIELD)->orderBy('id')->firstOrFail();
    $this->data = fn (array $more = []) => $more + [
        'type' => 'co_author', 'title' => 'Co-author for a marsh review', 'description' => str_repeat('We review studies of salt marshes. ', 3), 'expertise' => 'Remote sensing',
        'subjects' => [$this->field->slug], 'mode' => 'remote', 'country_code' => null, 'deadline' => null, 'visibility' => 'public', 'adult' => true,
    ];
    $this->store = fn (User $by, array $more = []) => $this->actingAs($by)->post('/app/network/collaborations', ($this->data)($more));
    $this->last = fn () => CollaborationRequest::query()->latest('id')->firstOrFail();
    $this->decide = fn (string $how, array $more = []) => $this->actingAs($this->admin)->post('/admin/collaborations/'.($this->last)()->ulid."/{$how}", $more + ['version' => ($this->last)()->fingerprint()]);
    $this->online = function (User $by, array $more = []): CollaborationRequest {
        DB::table('collaboration_trusted_authors')->insertOrIgnore(['user_id' => $by->id, 'since' => now()]);
        ($this->store)($by, $more)->assertSessionHasNoErrors();

        return ($this->last)();
    };
    $this->titles = function (?User $viewer, array $filters = []): array {
        $viewer === null ? auth()->logout() : $this->actingAs($viewer);

        return $this->get('/collaborations?'.http_build_query($filters))->assertOk()->viewData('results')->pluck('title')->all();
    };
});

it('waits for staff the first time, then appears straight away', function () {
    ($this->store)($this->ada)->assertRedirect('/app/network/collaborations')->assertSessionHasNoErrors();
    $post = ($this->last)();
    expect($post->status)->toBe('pending')->and($post->adult_confirmed_at)->not->toBeNull()->and(($this->titles)($this->ben))->toBe([]);
    $this->get("/collaborations/{$post->ulid}")->assertNotFound();
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'A collaboration request needs a check');

    ($this->decide)('accept')->assertSessionHasNoErrors();
    Notification::assertSentTo($this->ada, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'Your collaboration request is online');
    expect(($this->titles)(null))->toBe(['Co-author for a marsh review'])->and(AuditLog::query()->where('action', 'collaboration.accepted')->count())->toBe(1);
    $this->get("/collaborations/{$post->ulid}")->assertOk()->assertSee('Remote sensing')->assertSee('Adabel')->assertSee('noindex,follow', false)->assertDontSee('Report this request');

    ($this->store)($this->ada, ['title' => 'A second request']);
    expect(($this->last)()->status)->toBe('open');
});

it('refuses minors, incomplete posts and authors nobody can see', function () {
    ($this->store)($this->ada, ['adult' => false])->assertSessionHasErrors('adult');
    ($this->store)($this->ada, ['type' => 'job', 'title' => 'Short', 'description' => 'Short', 'subjects' => [], 'deadline' => now()->subDay()->toDateString(), 'visibility' => 'private', 'adult' => false])
        ->assertSessionHasErrors(['adult', 'type', 'title', 'description', 'subjects', 'deadline', 'visibility']);
    ($this->store)($this->ada, ['subjects' => ['no-such-subject']])->assertSessionHasErrors('subjects');
    profileOf($this->ada)->update(['visibility' => 'private']);
    ($this->store)($this->ada)->assertSessionHasErrors('post');
    auth()->logout();
    $this->post('/app/network/collaborations')->assertRedirect('/login');
    expect(CollaborationRequest::query()->count())->toBe(0);
});

it('goes back to the author with a reason, and is checked again', function () {
    $post = ($this->online)($this->ada);
    ($this->decide)('return', ['note' => 'short'])->assertSessionHasErrors('note');
    ($this->decide)('return', ['note' => 'Please remove the price.'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->ada, PlatformNotice::class, fn (PlatformNotice $n) => in_array('Reason: Please remove the price.', $n->lines(), true));
    expect(($this->titles)($this->ben))->toBe([]);
    $this->actingAs($this->ada)->get("/app/network/collaborations/{$post->ulid}/edit")->assertInertia(fn (AssertableInertia $p) => $p->component('App/Collaborations/Form')->where('post.note', 'Please remove the price.'));

    $this->put("/app/network/collaborations/{$post->ulid}", ($this->data)(['title' => 'A corrected request']))->assertSessionHasNoErrors();
    expect($post->refresh()->status)->toBe('pending');
    ($this->decide)('accept');
    expect($post->refresh()->status)->toBe('open')->and($post->staff_note)->toBeNull();
});

it('does not let staff decide about a text they did not read', function () {
    ($this->store)($this->ada);
    $read = ($this->last)()->fingerprint();
    $this->put('/app/network/collaborations/'.($this->last)()->ulid, ($this->data)(['title' => 'Something else entirely']));
    ($this->decide)('accept', ['version' => $read])->assertSessionHasErrors('post');
    expect(($this->last)()->status)->toBe('pending');
});

it('closes, opens again, ends and is limited to five at once', function () {
    $post = ($this->online)($this->ada, ['deadline' => now()->addDays(10)->toDateString()]);
    $url = "/app/network/collaborations/{$post->ulid}";
    $this->post("{$url}/close");
    expect(($this->titles)($this->ben))->toBe([]);
    $this->actingAs($this->ada)->post("{$url}/reopen")->assertSessionHasNoErrors();
    expect(($this->titles)($this->ben))->toHaveCount(1);

    $this->travel(11)->days();
    expect(($this->titles)($this->ben))->toBe([])->and($post->refresh()->state())->toBe('ended');
    $this->actingAs($this->ada)->post("{$url}/reopen")->assertSessionHasErrors('post');
    foreach (range(1, 5) as $i) {
        ($this->online)($this->ada, ['title' => "Request number {$i}"]);
    }
    ($this->store)($this->ada)->assertSessionHasErrors('post');
    $this->put($url, ($this->data)())->assertSessionHasErrors('post');
    $this->delete('/app/network/collaborations/'.($this->last)()->ulid)->assertRedirect('/app/network/collaborations');
    $this->put($url, ($this->data)())->assertSessionHasNoErrors();
    expect($post->refresh()->state())->toBe('open');
    $this->travel(181)->days();
    expect(($this->titles)($this->ben))->toBe([]);
});

it('keeps members away from the posts of others', function () {
    $url = '/app/network/collaborations/'.($this->online)($this->ada)->ulid;
    $this->actingAs($this->ben);
    $this->get("{$url}/edit")->assertNotFound();
    $this->put($url, ($this->data)())->assertNotFound();
    $this->post("{$url}/close")->assertNotFound();
    $this->delete($url)->assertNotFound();
    expect(($this->last)()->status)->toBe('open');
});

it('shows a post only to people who may see its author', function (Closure $hide, bool $member) {
    ($this->online)($this->ada);
    expect(($this->titles)(null))->toHaveCount(1)->and(($this->titles)($this->ben))->toHaveCount(1);
    $hide($this->ada, $this->ben);
    expect(($this->titles)(null))->toHaveCount(0)->and(($this->titles)($this->ben))->toHaveCount($member ? 1 : 0);
})->with([
    'post for members' => [fn () => CollaborationRequest::query()->update(['visibility' => 'members']), true],
    'profile for members' => [fn (User $a) => profileOf($a)->update(['visibility' => 'members']), true],
    'private profile' => [fn (User $a) => profileOf($a)->update(['visibility' => 'private']), false],
    'hidden by staff' => [fn (User $a) => profileOf($a)->forceFill(['hidden_at' => now()])->save(), false],
    'suspended' => [fn (User $a) => $a->forceFill(['status' => AccountStatus::Suspended])->save(), false],
]);

it('hides posts between members who blocked each other', function () {
    $post = ($this->online)($this->ada);
    $this->actingAs($this->ada)->post('/app/network/block/'.profileOf($this->ben)->username);
    expect(($this->titles)($this->ben))->toBe([]);
    $this->get("/collaborations/{$post->ulid}")->assertNotFound();
});

it('searches and filters', function () {
    $child = SubjectArea::query()->where('parent_id', $this->field->id)->orderBy('id')->firstOrFail();
    $other = SubjectArea::query()->where('level', SubjectArea::FIELD)->whereKeyNot($this->field->id)->orderBy('id')->firstOrFail();
    ($this->online)($this->ada, ['title' => 'Marsh plants 100% mapped', 'subjects' => [$child->slug], 'country_code' => 'IN', 'mode' => 'hybrid']);
    ($this->online)($this->ada, ['title' => 'Grant for old maps', 'type' => 'grant', 'subjects' => [$other->slug], 'expertise' => 'Archives']);
    [$marsh, $grant] = [['Marsh plants 100% mapped'], ['Grant for old maps']];

    expect(($this->titles)($this->ben))->toBe([...$grant, ...$marsh])
        ->and(($this->titles)($this->ben, ['q' => 'plants mapped']))->toBe($marsh)
        ->and(($this->titles)($this->ben, ['q' => 'archives']))->toBe($grant)
        ->and(($this->titles)($this->ben, ['q' => '100%']))->toBe($marsh)
        ->and(($this->titles)($this->ben, ['q' => 'p_ants']))->toBe([])
        ->and(($this->titles)($this->ben, ['type' => 'grant']))->toBe($grant)
        ->and(($this->titles)($this->ben, ['subject' => $this->field->slug]))->toBe($marsh)
        ->and(($this->titles)($this->ben, ['subject' => $child->slug]))->toBe($marsh)
        ->and(($this->titles)($this->ben, ['country' => 'in', 'mode' => 'hybrid']))->toBe($marsh)
        ->and(($this->titles)($this->ben, ['subject' => 'nonsense']))->toBe([]);
    $this->get('/collaborations')->assertSee('noindex,follow', false);
});

it('keeps a copy of a reported post', function () {
    $post = ($this->online)($this->ada);
    $path = '/app/report/'.profileOf($this->ada)->username;
    $this->actingAs($this->ben)->get($post->url())->assertSee('Report this request');
    $this->get("{$path}?post={$post->ulid}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('post.title', $post->title));
    $report = ['reason' => 'spam', 'details' => 'Asks for money in the text.'];
    $this->post($path, $report + ['post' => 'nonsense'])->assertNotFound();
    $this->post($path, $report + ['post' => $post->ulid])->assertSessionHasNoErrors();
    $post->delete();
    expect(ContentReport::query()->sole()->snapshot['post'])->toEqual(['kind' => 'collaboration request', 'title' => $post->title, 'text' => trim($post->description)."\n\nRemote sensing"]);
});

it('is checked by staff only, and never by the author', function () {
    ($this->store)($this->ada);
    $url = '/admin/collaborations/'.($this->last)()->ulid;
    $this->get('/admin/collaborations')->assertNotFound();
    $this->post("{$url}/accept")->assertNotFound();
    $this->actingAs($this->admin)->get('/admin/collaborations')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Collaborations/Index')->where('counts.pending', 1)->where('posts.data.0.author.name', $this->ada->name));

    ($this->store)($this->admin);
    expect(($this->last)()->status)->toBe('open');
    ($this->decide)('return', ['note' => 'This is my own post.'])->assertNotFound();
    $this->get('/admin/collaborations?show=open')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.open', 0)->where('posts.total', 0));
});

it('exports, cleans up and forgets', function () {
    $post = ($this->online)($this->ada);
    $data = app(NetworkingPersonalData::class);
    expect(json_encode($data->export($this->ada->id)))->toContain('Co-author for a marsh review')->and(json_encode($data->export($this->ben->id)))->not->toContain('marsh review');

    $this->travel(180 + 360)->days();
    $this->artisan('collaborations:purge')->assertSuccessful();
    expect($post->fresh())->not->toBeNull();
    $this->travel(10)->days();
    $this->artisan('collaborations:purge')->assertSuccessful();
    expect($post->fresh())->toBeNull()->and(DB::table('collaboration_request_subjects')->count())->toBe(0);

    ($this->online)($this->ada);
    $data->anonymise($this->ada->id);
    expect(CollaborationRequest::query()->count())->toBe(0)->and(DB::table('collaboration_trusted_authors')->count())->toBe(0);
});
