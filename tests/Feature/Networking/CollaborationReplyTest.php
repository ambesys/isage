<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Moderation\Models\ContentReport;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Notifications\Notifications\PlatformNotice;

beforeEach(function () {
    $person = fn (string $name): User => member(['email' => strtolower($name).'@uni.example'], ['display_name' => $name, 'visibility' => 'public']);
    [$this->ada, $this->ben, $this->cem] = array_map($person, ['Adabel', 'Benedikt', 'Cemile']);
    Notification::fake();
    $this->post = (new CollaborationRequest)->forceFill(['user_id' => $this->ada->id, 'type' => 'grant', 'title' => 'Partners for a coastal grant', 'description' => 'We prepare a grant application.',
        'mode' => 'remote', 'visibility' => 'public', 'status' => 'open', 'adult_confirmed_at' => now(), 'published_at' => now(), 'expires_at' => now()->addDays(30)]);
    $this->post->save();
    $this->base = '/app/network/collaborations';
    $this->reply = fn (User $by, array $more = []) => $this->actingAs($by)->post("{$this->base}/{$this->post->ulid}/reply", $more + ['message' => 'I led two coastal projects and can help.', 'adult' => true]);
    $this->last = fn (): CollaborationReply => CollaborationReply::query()->latest('id')->firstOrFail();
    $this->answer = fn (User $by, string $how) => $this->actingAs($by)->post("{$this->base}/replies/".($this->last)()->ulid."/{$how}");
    $this->replies = fn (Closure $check) => $this->actingAs($this->ada)->get("{$this->base}/{$this->post->ulid}/replies")->assertOk()->assertInertia(fn (AssertableInertia $p) => $check($p->component('App/Collaborations/Replies')));
    $this->mine = fn (User $user, Closure $check) => $this->actingAs($user)->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $check($p->component('App/Collaborations/Index')));
});

it('shares the addresses only after the author says yes', function () {
    $this->get($this->post->url())->assertOk()->assertSee('Sign in to reply');
    $this->actingAs($this->ben)->get($this->post->url())->assertSee('Reply to this request');
    $this->get("{$this->base}/{$this->post->ulid}/reply")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Collaborations/Reply')->where('obstacle', null)->where('email', 'benedikt@uni.example'));
    ($this->reply)($this->ben)->assertRedirect($this->base)->assertSessionHasNoErrors();
    Notification::assertSentTo($this->ada, PlatformNotice::class, fn (PlatformNotice $n, array $channels) => $n->title() === 'Someone replied to your collaboration request' && $channels === ['mail', 'database']);
    $this->get($this->post->url())->assertSee('You replied to this request')->assertDontSee('Reply to this request');

    ($this->replies)(fn ($p) => $p->where('replies.data.0.name', 'Benedikt')->where('replies.data.0.status', 'sent')->where('replies.data.0.email', null));
    ($this->mine)($this->ada, fn ($p) => $p->where('posts.data.0.replies', 1)->where('posts.data.0.unanswered', 1));
    ($this->mine)($this->ben, fn ($p) => $p->where('sent.data.0.status', 'sent')->where('sent.data.0.email', null));

    ($this->answer)($this->ada, 'accept')->assertSessionHas('success');
    ($this->replies)(fn ($p) => $p->where('replies.data.0.email', 'benedikt@uni.example'));
    ($this->mine)($this->ben, fn ($p) => $p->where('sent.data.0.email', 'adabel@uni.example'));
    Notification::assertSentTo($this->ben, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'Your reply was accepted' && ! str_contains(implode($n->lines()), '@'));
    ($this->answer)($this->ada, 'decline')->assertSessionHas('error');
    expect(($this->last)()->status)->toBe('accepted');
});

it('tells the sender about a no, without the address', function () {
    ($this->reply)($this->ben);
    ($this->answer)($this->ada, 'decline')->assertSessionHas('success');
    Notification::assertSentTo($this->ben, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'An answer to your reply');
    ($this->mine)($this->ben, fn ($p) => $p->where('sent.data.0.status', 'declined')->where('sent.data.0.email', null));
    ($this->replies)(fn ($p) => $p->where('replies.data.0.email', null));
    ($this->reply)($this->ben)->assertSessionHasErrors('message');
});

it('refuses minors, empty messages, authors, unseen senders and ended requests', function () {
    ($this->reply)($this->ben, ['adult' => false, 'message' => 'Hi'])->assertSessionHasErrors(['adult', 'message']);
    ($this->reply)($this->ada)->assertSessionHasErrors('message');
    profileOf($this->ben)->update(['visibility' => 'private']);
    ($this->reply)($this->ben)->assertSessionHasErrors('message');
    auth()->logout();
    $this->post("{$this->base}/{$this->post->ulid}/reply")->assertRedirect('/login');
    $this->travel(31)->days();
    ($this->reply)($this->cem)->assertNotFound();
    expect(CollaborationReply::query()->count())->toBe(0);
});

it('lets the sender withdraw until there is an answer', function () {
    ($this->reply)($this->ben);
    $url = "{$this->base}/replies/".($this->last)()->ulid;
    $this->actingAs($this->cem)->delete($url)->assertSessionHas('error');
    $this->actingAs($this->ben)->delete($url)->assertSessionHas('success');
    ($this->replies)(fn ($p) => $p->where('replies.total', 0));
    ($this->answer)($this->ada, 'accept')->assertSessionHas('error');
    ($this->reply)($this->ben)->assertSessionHasErrors('message');
    expect(($this->last)()->status)->toBe('withdrawn');
});

it('shows replies to the author only', function () {
    ($this->reply)($this->ben);
    foreach ([$this->ben, $this->cem] as $other) {
        $this->actingAs($other)->get("{$this->base}/{$this->post->ulid}/replies")->assertNotFound();
        ($this->answer)($other, 'accept')->assertNotFound();
    }
    expect(($this->last)()->status)->toBe('sent');
});

it('takes the address back when a profile is no longer visible', function (Closure $hide) {
    ($this->reply)($this->ben);
    ($this->answer)($this->ada, 'accept');
    $hide($this->ben);
    ($this->replies)(fn ($p) => $p->where('replies.data.0.name', null)->where('replies.data.0.message', null)->where('replies.data.0.email', null));
})->with([
    'private' => [fn (User $u) => profileOf($u)->update(['visibility' => 'private'])],
    'suspended' => [fn (User $u) => $u->forceFill(['status' => AccountStatus::Suspended])->save()],
]);

it('does not accept someone the author cannot see, or for a returned request', function () {
    ($this->reply)($this->ben);
    profileOf($this->ben)->update(['visibility' => 'private']);
    ($this->answer)($this->ada, 'accept')->assertSessionHas('error');
    profileOf($this->ben)->update(['visibility' => 'public']);
    $this->post->forceFill(['status' => 'returned'])->save();
    ($this->answer)($this->ada, 'accept')->assertSessionHas('error');
    $this->post->forceFill(['status' => 'closed'])->save();
    ($this->answer)($this->ada, 'accept')->assertSessionHas('success');
});

it('deletes the replies between two members after a block', function () {
    ($this->reply)($this->ben);
    ($this->reply)($this->cem);
    $this->actingAs($this->ben)->post('/app/network/block/'.profileOf($this->ada)->username);
    expect(CollaborationReply::query()->pluck('user_id')->all())->toBe([$this->cem->id]);
    ($this->reply)($this->ben)->assertNotFound();
});

it('lets only the author report a reply', function () {
    ($this->reply)($this->ben);
    $path = '/app/report/'.profileOf($this->ben)->username;
    $data = ['reason' => 'harassment', 'details' => 'The message insults me.', 'post' => ($this->last)()->ulid];
    $this->actingAs($this->cem)->post($path, $data)->assertNotFound();
    $this->actingAs($this->ada)->get("{$path}?post={$data['post']}")->assertInertia(fn (AssertableInertia $p) => $p->where('post.kind', 'reply'));
    $this->post($path, $data)->assertSessionHasNoErrors();
    expect(ContentReport::query()->sole()->snapshot['post'])->toEqual(['kind' => 'reply', 'title' => 'Partners for a coastal grant', 'text' => 'I led two coastal projects and can help.']);
});

it('exports both sides without addresses, and forgets', function () {
    ($this->reply)($this->ben);
    ($this->answer)($this->ada, 'accept');
    $data = app(NetworkingPersonalData::class);
    foreach ([$this->ada, $this->ben] as $user) {
        expect(json_encode($data->export($user->id)))->toContain('I led two coastal projects')->not->toContain('@uni.example');
    }
    $data->anonymise($this->ben->id);
    expect(DB::table('collaboration_replies')->count())->toBe(0);
});
