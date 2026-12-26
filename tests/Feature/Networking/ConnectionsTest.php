<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Connections;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\ProfileSectionVisibility;
use Modules\Shared\Enums\Visibility;

beforeEach(function () {
    $person = fn (string $name): User => member([], ['display_name' => $name, 'visibility' => 'public']);
    [$this->ada, $this->ben, $this->cem] = array_map($person, ['Adabel', 'Benedikt', 'Cemile']);
    Notification::fake();
    $this->url = fn (User $user) => profileOf($user)->publicUrl();
    $this->ask = fn (User $by, User $whom, string $reason = 'same_field') => $this->actingAs($by)->post('/app/network/connect/'.profileOf($whom)->username, ['reason' => $reason]);
    $this->answer = fn (User $by, User $whom, string $how) => $this->actingAs($by)->post("/app/network/requests/{$whom->ulid}/{$how}");
    $this->connect = function (User $a, User $b): void {
        ($this->ask)($a, $b);
        ($this->answer)($b, $a, 'accept');
    };
    $this->lists = fn (User $user, Closure $check) => $this->actingAs($user)->get('/app/network/connections')->assertOk()->assertInertia(fn (AssertableInertia $p) => $check($p->component('App/Network/Connections')));
    $this->connected = fn (): int => DB::table('connections')->count();
    $this->requests = fn (): int => DB::table('connection_requests')->count();
});

it('asks with a reason, and connects when the other member accepts', function () {
    $this->actingAs($this->ada)->get(($this->url)($this->ben))->assertOk()->assertSee('Connect with Benedikt');
    $this->get('/app/network/connect/'.profileOf($this->ben)->username)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Network/Connect')->where('obstacle', null)->has('reasons', 6));
    ($this->ask)($this->ada, $this->ben, 'met')->assertRedirect('/app/network/connections')->assertSessionHasNoErrors();
    Notification::assertSentTo($this->ben, PlatformNotice::class, fn (PlatformNotice $n, array $channels) => $n->title() === 'Adabel would like to connect' && $n->lines()[0] === 'Reason: We met at an event.' && $channels === ['mail', 'database']);
    $this->get(($this->url)($this->ben))->assertSee('Request sent');
    $this->get('/app/network/connect/'.profileOf($this->ben)->username)->assertRedirect('/app/network/connections');
    ($this->ask)($this->ada, $this->ben);
    expect(($this->requests)())->toBe(1);
    Notification::assertSentToTimes($this->ben, PlatformNotice::class, 1);

    ($this->lists)($this->ada, fn ($p) => $p->where('sent.data.0.name', 'Benedikt')->where('received.total', 0)->where('connections.total', 0));
    ($this->lists)($this->ben, fn ($p) => $p->where('received.data.0.name', 'Adabel')->where('received.data.0.reason', 'We met at an event')->where('sent.total', 0));
    $this->get(($this->url)($this->ada))->assertSee('Answer request');

    ($this->answer)($this->ben, $this->ada, 'accept')->assertSessionHas('success');
    expect(($this->connected)())->toBe(1)->and(($this->requests)())->toBe(0);
    Notification::assertSentTo($this->ada, PlatformNotice::class, fn (PlatformNotice $n, array $channels) => $n->title() === 'You and Benedikt are now connected' && $channels === ['database']);
    foreach ([[$this->ada, 'Benedikt'], [$this->ben, 'Adabel']] as [$user, $name]) {
        ($this->lists)($user, fn ($p) => $p->where('connections.data.0.name', $name)->where('connections.total', 1)->where('received.total', 0)->where('sent.total', 0));
    }
    $this->get(($this->url)($this->ada))->assertSee('Connected')->assertDontSee('Connect with');
});

it('shows "connections only" sections to connections and nobody else', function () {
    profileOf($this->ben)->update(['bio' => 'Only for people I know well.']);
    ProfileSectionVisibility::set(profileOf($this->ben)->id, 'about', Visibility::Connections);
    $see = fn (User $user) => $this->actingAs($user)->get(($this->url)($this->ben))->assertOk();

    ($this->ask)($this->ada, $this->ben);
    $see($this->ada)->assertDontSee('people I know well');
    ($this->answer)($this->ben, $this->ada, 'accept');
    $see($this->ada)->assertSee('people I know well');
    $see($this->cem)->assertDontSee('people I know well');
    auth()->logout();
    $this->get(($this->url)($this->ben))->assertOk()->assertDontSee('people I know well');

    $this->actingAs($this->ben)->delete('/app/network/connections/'.$this->ada->ulid);
    $see($this->ada)->assertDontSee('people I know well');
});

it('does not tell the requester about a no', function () {
    ($this->ask)($this->ada, $this->ben);
    Notification::fake();
    ($this->answer)($this->ben, $this->ada, 'decline')->assertSessionHas('success');
    Notification::assertNothingSent();
    ($this->lists)($this->ben, fn ($p) => $p->where('received.total', 0));
    ($this->lists)($this->ada, fn ($p) => $p->where('sent.data.0.name', 'Benedikt'));
    $this->get(($this->url)($this->ben))->assertSee('Request sent');
    ($this->ask)($this->ada, $this->ben)->assertSessionHasNoErrors();
    Notification::assertNothingSent();
    $export = app(NetworkingPersonalData::class)->export($this->ada->id);
    expect($export['connection_requests_sent'][0]['status'])->toBe('waiting')
        ->and(app(NetworkingPersonalData::class)->export($this->ben->id)['connection_requests_received'][0]['status'])->toBe('declined');

    // Withdrawing looks the same with or without an answer.
    $this->delete('/app/network/requests/'.$this->ben->ulid)->assertRedirect();
    $this->get('/app/network/connect/'.profileOf($this->ben)->username)->assertInertia(fn (AssertableInertia $p) => $p->where('obstacle', fn ($o) => str_starts_with($o, 'You can ask Benedikt again from')));
    ($this->ask)($this->ada, $this->ben)->assertSessionHasErrors('reason');

    $this->travel(Connections::WAIT_DAYS)->days();
    $this->travel(1)->minutes();
    ($this->ask)($this->ada, $this->ben)->assertSessionHasNoErrors();
    ($this->lists)($this->ben, fn ($p) => $p->where('received.total', 1));
});

it('connects at once when both ask, also after a no', function () {
    ($this->ask)($this->ada, $this->ben);
    ($this->ask)($this->ben, $this->ada);
    expect(($this->connected)())->toBe(1)->and(($this->requests)())->toBe(0);

    ($this->ask)($this->ada, $this->cem);
    ($this->answer)($this->cem, $this->ada, 'decline');
    ($this->ask)($this->cem, $this->ada);
    expect(($this->connected)())->toBe(2);
    Notification::assertSentTo($this->ada, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'You and Cemile are now connected');
});

it('lets the one who removed a connection ask again, but not the other', function () {
    ($this->connect)($this->ada, $this->ben);
    Notification::fake();
    $this->actingAs($this->ada)->delete('/app/network/connections/'.$this->ben->ulid)->assertRedirect();
    expect(($this->connected)())->toBe(0);
    Notification::assertNothingSent();
    ($this->ask)($this->ben, $this->ada)->assertSessionHasErrors('reason');
    ($this->ask)($this->ada, $this->ben)->assertSessionHasNoErrors();
    ($this->answer)($this->ben, $this->ada, 'accept');
    expect(($this->connected)())->toBe(1);
});

it('refuses yourself, hidden profiles, made-up reasons and members who take no requests', function () {
    ($this->ask)($this->ada, $this->ada)->assertNotFound();
    ($this->ask)($this->ada, $this->ben, 'other')->assertSessionHasErrors('reason');
    profileOf($this->cem)->update(['visibility' => 'private']);
    ($this->ask)($this->ada, $this->cem)->assertNotFound();
    // Someone who hides their own profile cannot ask, because nobody would know who they are.
    ($this->ask)($this->cem, $this->ada)->assertSessionHasErrors('reason');

    $this->actingAs($this->ben)->put('/app/settings/privacy', ['indexing_opt_in' => false, 'show_in_directories' => true, 'accepts_connection_requests' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->ada->fresh())->get(($this->url)($this->ben))->assertDontSee('Connect with');
    ($this->ask)($this->ada, $this->ben)->assertSessionHasErrors('reason');
    expect(($this->requests)())->toBe(0);
    ($this->ask)($this->ben, $this->ada)->assertSessionHasNoErrors();
    auth()->logout();
    $this->get(($this->url)($this->ben))->assertOk()->assertDontSee('Connect with');
    $this->post('/app/network/connect/'.profileOf($this->ben)->username, ['reason' => 'met'])->assertRedirect('/login');
});

it('only lets the recipient answer, and only while the request is open', function () {
    ($this->ask)($this->ada, $this->ben);
    ($this->answer)($this->ada, $this->ben, 'accept')->assertSessionHas('error');
    ($this->answer)($this->cem, $this->ada, 'accept')->assertSessionHas('error');
    $this->actingAs($this->cem)->delete('/app/network/requests/'.$this->ben->ulid);
    expect(DB::table('connection_requests')->value('status'))->toBe('pending');

    // The one who asked hides their profile: no name, and no accepting someone unknown.
    profileOf($this->ada)->update(['visibility' => 'private']);
    ($this->lists)($this->ben, fn ($p) => $p->where('received.data.0.name', null));
    ($this->answer)($this->ben, $this->ada, 'accept')->assertSessionHas('error');
    profileOf($this->ada)->update(['visibility' => 'members']);

    $this->actingAs($this->ada)->delete('/app/network/requests/'.$this->ben->ulid);
    ($this->answer)($this->ben, $this->ada, 'accept')->assertSessionHas('error');
    expect(($this->connected)())->toBe(0);
});

it('leaves nothing between two members after a block', function () {
    ($this->connect)($this->ada, $this->ben);
    ($this->ask)($this->cem, $this->ada);
    foreach ([$this->ben, $this->cem] as $user) {
        $this->actingAs($this->ada)->post('/app/network/block/'.profileOf($user)->username);
    }
    expect(($this->connected)())->toBe(0)->and(($this->requests)())->toBe(0);
    ($this->ask)($this->ben, $this->ada)->assertNotFound();
});

it('exports, cleans up and deletes ended requests', function () {
    ($this->connect)($this->ada, $this->ben);
    ($this->ask)($this->cem, $this->ada, 'coauthor');
    $data = app(NetworkingPersonalData::class);
    $export = $data->export($this->ada->id);
    expect(array_column($export['connections'], 'name'))->toBe(['Benedikt'])
        ->and($export['connection_requests_received'][0])->toMatchArray(['name' => 'Cemile', 'reason' => 'We wrote or edited something together', 'status' => 'pending']);

    $this->artisan('connections:purge')->assertSuccessful();
    expect(($this->requests)())->toBe(1);
    $this->travel(Connections::WAIT_DAYS)->days();
    ($this->lists)($this->ada, fn ($p) => $p->where('received.total', 0));
    $this->artisan('connections:purge')->assertSuccessful();
    expect(($this->requests)())->toBe(0);
    $data->anonymise($this->ada->id);
    expect(($this->connected)())->toBe(0);
});
