<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Models\EmailTemplate;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Notifications\Support\NotificationTypes;

beforeEach(function () {
    $this->staff = staff('super_admin');
    $this->notice = new PlatformNotice('welcome', 'Welcome to us', ['Line one.', 'Line two.'], 'Open', url('/app'));
    $this->save = fn (string $subject, string $body, string $type = 'welcome') => $this->actingAs($this->staff)->from("/admin/emails/{$type}")->put("/admin/emails/{$type}", compact('subject', 'body'));
});

test('e-mails keep the built-in text until staff change it', function () {
    $mail = $this->notice->toMail(member());
    expect($mail->subject)->toBe('Welcome to us · '.brand('name'))->and($mail->introLines)->toBe(['Line one.', 'Line two.'])->and($mail->actionUrl)->toBe(url('/app'));
});

test('staff can add words around the message, and go back', function () {
    ($this->save)('{brand}: {title}', "Dear {name},\n\n{message}\n\nThe {brand} team")->assertSessionHasNoErrors();
    $mail = $this->notice->toMail(member(['name' => 'Ada Test']));
    expect($mail->subject)->toBe(brand('name').': Welcome to us')
        ->and($mail->introLines)->toBe(['Dear Ada Test,', 'Line one.', 'Line two.', 'The '.brand('name').' team'])
        ->and($mail->greeting)->toBe('Welcome to us')->and($mail->actionText)->toBe('Open');
    // Other types and the in-app notice do not change.
    expect((new PlatformNotice('security_alert', 'T', ['x']))->toMail(member())->introLines)->toBe(['x'])
        ->and($this->notice->toArray(member())['body'])->toBe('Line one. Line two.')
        ->and($this->notice->toMail(new AnonymousNotifiable)->introLines[0])->toBe('Dear member,');

    $this->delete('/admin/emails/welcome')->assertSessionHasNoErrors();
    expect($this->notice->toMail(member())->introLines)->toBe(['Line one.', 'Line two.'])
        ->and(DB::table('audit_logs')->whereIn('action', ['email_template.updated', 'email_template.reset'])->count())->toBe(2);
});

test('the message cannot be removed and only known placeholders work', function (string $subject, string $body, string $field, string $reason) {
    ($this->save)($subject, $body, 'security_alert')->assertInvalid([$field => $reason]);
    $this->postJson('/admin/emails/security_alert/preview', compact('subject', 'body'))->assertStatus(422)->assertJsonValidationErrors($field);
    expect(EmailTemplate::query()->count())->toBe(0);
})->with([
    'no message' => ['Hi', 'Hello', 'body', 'must contain {message}'],
    'message inside a sentence' => ['Hi', 'We say {message} to you', 'body', 'on a line of its own'],
    'message twice' => ['Hi', "{message}\n\n{message}", 'body', 'once'],
    'unknown' => ['Hi', "{message}\n\n{password}", 'body', '{password} cannot be used'],
    'name in the subject' => ['{name}', '{message}', 'subject', '{name} cannot be used'],
    'empty subject' => ['', '{message}', 'subject', 'required'],
]);

test('names and staff text stay plain text', function () {
    ($this->save)('{title}', "Dear {name}, **read** <b>this</b> [here](https://example.org)\n\n{message}");
    $html = (string) $this->notice->toMail(member(['name' => '{title} [x](https://evil.example)']))->render();
    expect(html_entity_decode(strip_tags($html)))->toContain('Dear {title} [x](https://evil.example), **read** <b>this</b> [here](https://example.org)')
        ->and($html)->not->toMatch('/<a[^>]+(evil|example\.org)/');
});

test('the preview shows the text before it is saved', function () {
    $this->actingAs($this->staff)->postJson('/admin/emails/data_request/preview', ['subject' => 'Now: {title}', 'body' => "Hello {name}\n\n{message}"])
        ->assertOk()->assertJsonPath('subject', 'Now: Example heading')
        ->assertJsonPath('html', fn (string $html) => str_contains(html_entity_decode($html), 'Hello '.$this->staff->name) && str_contains($html, 'Example button'));
    expect(EmailTemplate::query()->count())->toBe(0);
});

test('every type that is sent by e-mail is listed, and only for staff who manage settings', function () {
    $types = array_keys(array_filter(NotificationTypes::TYPES, fn (array $t) => $t['mail']));
    $this->actingAs($this->staff)->get('/admin/emails')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('groups', fn ($groups) => collect($groups)->flatten(1)->pluck('type')->sort()->values()->all() === collect($types)->sort()->values()->all()));
    $this->get('/admin/emails/security_alert')->assertInertia(fn (AssertableInertia $p) => $p->where('required', true)->where('template.body', '{message}'));
    $this->get('/admin/emails/new_follower')->assertNotFound();
    $this->actingAs(staff('content_moderator'))->get('/admin/emails')->assertForbidden();
    $this->put('/admin/emails/welcome', ['subject' => 'x', 'body' => '{message}'])->assertForbidden();
    $this->actingAs(member())->get('/admin/emails')->assertNotFound();
});
