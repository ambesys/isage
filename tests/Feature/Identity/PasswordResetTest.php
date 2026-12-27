<?php

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Notifications\ResetPasswordLink;

it('gives the same answer whether or not an account exists', function () {
    Notification::fake();
    $member = member();

    foreach ([$member->email, 'nobody@example.org', $member->email] as $email) {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', trans('passwords.sent'));
    }

    Notification::assertSentToTimes($member, ResetPasswordLink::class, 1);
    expect(new ResetPasswordLink('x'))->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('resets the password with the link, and a wrong link says nothing about the account', function () {
    Notification::fake();
    $member = member();
    $this->post('/forgot-password', ['email' => $member->email]);
    $token = Notification::sent($member, ResetPasswordLink::class)->first()->token;
    $new = ['password' => 'a-Long-new-pass-73', 'password_confirmation' => 'a-Long-new-pass-73'];

    $wrong = trans('passwords.token');
    $this->post('/reset-password', ['email' => $member->email, 'token' => 'wrong', ...$new])->assertSessionHasErrors(['email' => $wrong]);
    $this->post('/reset-password', ['email' => 'nobody@example.org', 'token' => 'wrong', ...$new])->assertSessionHasErrors(['email' => $wrong]);
    $this->post('/reset-password', ['email' => $member->email, 'token' => $token, ...$new])->assertSessionHasNoErrors();

    $this->post('/login', ['email' => $member->email, 'password' => $new['password']]);
    $this->assertAuthenticatedAs($member->fresh());
});

it('limits reset links and reset attempts', function () {
    Notification::fake();
    foreach (range(1, 10) as $i) {
        $this->post('/forgot-password', ['email' => "a{$i}@example.org"])->assertRedirect();
        $this->post('/reset-password', ['email' => 'a@example.org'])->assertRedirect();
    }
    $this->post('/forgot-password', ['email' => 'b@example.org'])->assertTooManyRequests();
    $this->post('/reset-password', ['email' => 'b@example.org'])->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/forgot-password', ['email' => 'b@example.org'])->assertRedirect();
});

it('stops one visitor from trying many accounts', function () {
    foreach (range(1, 30) as $i) {
        $this->post('/login', ['email' => "a{$i}@example.org", 'password' => 'wrong'])->assertRedirect();
    }
    $this->post('/login', ['email' => 'b@example.org', 'password' => 'wrong'])->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => 'b@example.org', 'password' => 'wrong'])->assertRedirect();
});
