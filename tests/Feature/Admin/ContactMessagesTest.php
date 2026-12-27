<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\SupportTicket;

beforeEach(function () {
    $this->send = function (array $more = []): SupportTicket {
        $this->post('/contact', [...['name' => 'Vera Visitor', 'email' => 'vera@example.org', 'category' => 'privacy', 'subject' => 'A & B?', 'body' => "First line of my question.\n<b>Second</b>"], ...$more])->assertSessionHasNoErrors();

        return SupportTicket::query()->latest('id')->firstOrFail();
    };
});

test('a new message tells staff who may read it, without the sender or the text', function () {
    Notification::fake();
    $support = staff('support_admin');
    $moderator = staff('content_moderator');
    ($this->send)();
    Notification::assertSentTo($support, PlatformNotice::class, fn (PlatformNotice $n) => ! str_contains((string) json_encode([$n->title(), $n->lines()]), 'Vera') && str_contains((string) json_encode($n->lines()), 'Privacy'));
    Notification::assertNotSentTo($moderator, PlatformNotice::class);
});

test('staff read, close and reopen a message', function () {
    $ticket = ($this->send)();
    $this->actingAs(staff('support_admin'))->get('/admin/messages')->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Messages/Index')->where('open', 1)->where('messages.data.0.subject', 'A & B?'));
    $this->get("/admin/messages/{$ticket->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->where('message.email', 'vera@example.org')
        ->where('message.reply', 'mailto:vera%40example.org?subject=Re%3A%20A%20%26%20B%3F')->where('member', null));

    $this->put("/admin/messages/{$ticket->ulid}", ['open' => false])->assertRedirect('/admin/messages');
    expect($ticket->fresh()->status)->toBe('closed')->and($ticket->fresh()->closed_by)->not->toBeNull();
    $this->get('/admin/messages')->assertInertia(fn (AssertableInertia $p) => $p->where('open', 0)->has('messages.data', 0));
    $this->get('/admin/messages?show=closed')->assertInertia(fn (AssertableInertia $p) => $p->has('messages.data', 1));
    $this->put("/admin/messages/{$ticket->ulid}", ['open' => true]);
    expect($ticket->fresh()->only(['status', 'closed_at', 'closed_by']))->toBe(['status' => 'open', 'closed_at' => null, 'closed_by' => null])
        ->and(DB::table('audit_logs')->whereIn('action', ['support.closed', 'support.reopened'])->count())->toBe(2);
});

test('nobody else can read messages', function () {
    $ticket = ($this->send)();
    foreach (['/admin/messages', "/admin/messages/{$ticket->ulid}"] as $url) {
        $this->actingAs(member())->get($url)->assertNotFound();
        $this->actingAs(staff('content_moderator'))->get($url)->assertForbidden();
    }
    $this->put("/admin/messages/{$ticket->ulid}", ['open' => false])->assertForbidden();
});

test('staff see when the address is not the one of the account', function () {
    /** @var User $sender */
    $sender = member(['email' => 'real@example.org']);
    $this->actingAs($sender);
    $other = ($this->send)();
    $same = ($this->send)(['email' => 'Real@example.org']);
    $this->actingAs(staff('support_admin'));
    $this->get("/admin/messages/{$other->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->where('member.same_email', false));
    $this->get("/admin/messages/{$same->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->where('member.same_email', true));
});

test('closed messages are deleted after a year, open ones stay', function () {
    $make = fn (string $status, $closed) => SupportTicket::query()->create(['name' => 'x', 'email' => 'x@example.org', 'category' => 'general', 'subject' => $status, 'body' => 'x', 'status' => $status, 'closed_at' => $closed]);
    $make('closed', now()->subMonths(13));
    $keep = [$make('closed', now()->subMonths(11))->id, $make('open', null)->id];
    $this->travel(2)->minutes();
    $this->artisan('support:purge')->assertSuccessful();
    expect(SupportTicket::query()->orderBy('id')->pluck('id')->all())->toBe($keep);
});

it('lets anyone report a problem with an organization page through the contact form', function () {
    $organization = organization();
    $page = '/organization/'.$organization->slug;

    $this->get($page)->assertOk()->assertSee(route('contact', ['page' => $page]));
    $this->get('/contact?page='.urlencode($page))->assertOk()
        ->assertSee('value="Problem with the page '.$page.'"', false)->assertSee('value="report" selected', false);
});

it('ignores anything that is not a plain page address', function (string $page) {
    $this->get('/contact?page='.urlencode($page))->assertOk()->assertDontSee('Problem with the page');
})->with(['https://example.org/x', '//example.org', '/a b "quoted"', '/x?y=<b>']);
