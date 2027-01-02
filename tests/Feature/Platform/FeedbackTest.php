<?php

use Modules\Platform\Models\SupportTicket;

it('shows the button to signed-in members, and not in the staff area or in popups', function () {
    $this->get('/about')->assertDontSee('data-feedback', false);
    $this->actingAs(member());
    foreach (['/about', '/app', '/app/membership'] as $page) {
        $this->get($page)->assertOk()->assertSee('data-feedback-open', false);
    }
    $this->get('/app/profile/panel/about')->assertOk()->assertDontSee('data-feedback', false);
    $this->actingAs(staff('support_admin'))->get('/admin/messages')->assertOk()->assertDontSee('data-feedback', false);
});

it('puts feedback with the contact messages, with the page it is about', function () {
    $user = member();
    $this->postJson('/feedback', ['body' => 'Nice page.'])->assertUnauthorized();
    $this->actingAs($user)->postJson('/feedback', ['body' => 'No'])->assertJsonValidationErrors('body');
    $this->postJson('/feedback', ['body' => 'The certificate page is clear.', 'page' => '/app/membership'])->assertNoContent();
    $this->postJson('/feedback', ['body' => 'Something else.', 'page' => 'https://example.org/?token=1'])->assertNoContent();

    $tickets = SupportTicket::query()->oldest('id')->get();
    expect($tickets->pluck('subject')->all())->toBe(['Feedback on /app/membership', 'Feedback'])
        ->and($tickets[0]->only(['user_id', 'name', 'email', 'category', 'status']))->toBe(['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'category' => 'feedback', 'status' => 'open']);
});
