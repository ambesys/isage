<?php

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Modules\Admin\Services\Attention;
use Modules\Admin\Services\ServerHealth;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Moderation\Models\ModerationAppeal;
use Modules\Moderation\Models\ModerationCase;
use Modules\Platform\Models\SupportTicket;
use Modules\Verification\Models\VerificationRequest;

/** Saves a row that has been waiting for some days. */
function waiting(object $model, array $values, int $days = 0): object
{
    $model->timestamps = false;
    $at = now()->subDays($days);
    $model->forceFill($values + ['created_at' => $at, 'updated_at' => $at])->save();

    return $model;
}

function serverChecks(array $checks): void
{
    app()->bind(ServerHealth::class, fn () => new class($checks) extends ServerHealth
    {
        public function __construct(private array $given) {}

        public function checks(): array
        {
            return $this->given;
        }
    });
}

beforeEach(function () {
    serverChecks([]);
    $this->message = fn (int $days) => waiting(new SupportTicket, ['name' => 'Ann', 'email' => 'ann@example.org', 'category' => 'general', 'subject' => 'Hello', 'body' => 'Hi', 'status' => 'open'], $days);
    $this->name = fn (User $user, int $days) => waiting(new NameChange, ['user_id' => $user->id, 'previous_name' => 'A B', 'given_name' => 'A', 'family_name' => 'C', 'reason' => 'Marriage', 'status' => 'pending'], $days);
    $this->request = fn (User $user, string $kind, string $status, int $days, int $due) => waiting(new VerificationRequest, [
        'requester_user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id, 'kind' => $kind, 'status' => $status,
        'submitted_at' => now()->subDays($days), 'sla_due_at' => now()->addDays($due),
    ], $days);
    $this->keys = fn (User $staff) => array_column(app(Attention::class)->for($staff) ?? [], 'key');
});

it('puts urgent reports first, then late work, then the oldest', function () {
    $member = member();
    ($this->message)(1);
    ($this->name)($member, 2);
    ($this->request)($member, 'affiliation', 'submitted', 9, 5); // older, but its own date has not passed
    waiting(new ModerationCase, ['user_id' => $member->id, 'status' => 'open', 'is_urgent' => true]);
    $owner = staff('super_admin');

    expect(($this->keys)($owner))->toBe(['reports', 'verification', 'name_changes', 'messages']);

    ($this->message)(6);
    $items = app(Attention::class)->for($owner);
    expect(array_column($items, 'key'))->toBe(['reports', 'messages', 'verification', 'name_changes'])
        ->and($items[1])->toMatchArray(['count' => 2, 'late' => 1, 'url' => '/admin/messages', 'since' => '6 days ago'])
        ->and($items[2])->toMatchArray(['count' => 1, 'late' => 0]);
});

it('counts verification requests as late after their own date, and leaves out those waiting for the member', function () {
    $member = member();
    ($this->request)($member, 'affiliation', 'under_review', 15, -1);
    ($this->request)($member, 'affiliation', 'more_info_requested', 20, -6);
    ($this->request)($member, 'affiliation', 'decided', 20, -6);

    expect(app(Attention::class)->for(staff('super_admin')))->toHaveCount(1)
        ->{0}->toMatchArray(['key' => 'verification', 'count' => 1, 'late' => 1]);
});

it('shows staff only the queues they may open', function () {
    $member = member();
    ($this->message)(0);
    ($this->name)($member, 0);
    ($this->request)($member, 'affiliation', 'submitted', 0, 14);
    $case = waiting(new ModerationCase, ['user_id' => $member->id, 'status' => 'closed']);
    waiting(new ModerationAppeal, ['case_id' => $case->id, 'statement' => 'Please look again', 'status' => 'open']);

    expect(($this->keys)(staff('super_admin')))->toEqualCanonicalizing(['messages', 'name_changes', 'verification', 'appeals'])
        ->and(($this->keys)(staff('verification_officer')))->toEqualCanonicalizing(['name_changes', 'verification'])
        ->and(($this->keys)(staff('organization_admin')))->toBe([]) // decides on organizations only
        ->and(($this->keys)(staff('content_moderator')))->toContain('appeals')->not->toContain('name_changes', 'verification');

    // Every link opens for the person who sees it.
    foreach (['super_admin', 'verification_officer', 'content_moderator'] as $role) {
        $staff = staff($role);
        foreach (app(Attention::class)->for($staff) as $item) {
            $this->actingAs($staff)->get($item['url'])->assertOk();
        }
        $this->flushSession();
    }
});

it('does not show staff a report about themselves', function () {
    $moderator = staff('content_moderator');
    waiting(new ModerationCase, ['user_id' => $moderator->id, 'status' => 'open']);

    expect(($this->keys)($moderator))->toBe([])->and(($this->keys)(staff('content_moderator')))->toBe(['reports']);
});

it('puts server problems on top, for those who look after the server', function () {
    serverChecks([
        ['key' => 'disk', 'label' => 'Site disk', 'value' => '85% used', 'ok' => false, 'advice' => 'Free up space.'],
        ['key' => 'backups', 'label' => 'Off-server backups', 'value' => 'Not set up', 'ok' => true, 'advice' => null],
    ]);
    ($this->message)(30);

    expect(app(Attention::class)->for(staff('platform_admin')))->toHaveCount(2)
        ->{0}->toMatchArray(['key' => 'disk', 'label' => 'Site disk: 85% used', 'count' => null, 'note' => 'Free up space.', 'url' => '#server-title'])
        ->and(($this->keys)(staff('membership_admin')))->toBe(['messages']);
});

it('is on the admin home, and says when nothing is waiting', function () {
    $this->actingAs(staff('super_admin'))->get('/admin')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('attention', [])->where('limits', ['urgent_report_hours' => 24, 'report_days' => 2, 'appeal_days' => 7, 'verification_days' => 14, 'other_days' => 5])->missing('stats.support_open'));
    ($this->message)(0);
    Carbon::setTestNow(now()->addMinute());
    $this->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('attention.0.label', 'Contact messages')->where('attention.0.count', 1));
});

it('counts reports, appeals and other work as late after the times set in Admin → Settings', function () {
    $member = member();
    $case = fn (bool $urgent, int $hours) => waiting(new ModerationCase, ['user_id' => $member->id, 'status' => 'open', 'is_urgent' => $urgent, 'created_at' => now()->subHours($hours)]);
    $case(true, 23);
    $case(true, 25);
    $case(false, 47);
    $case(false, 49);
    foreach ([6, 8] as $days) {
        $closed = waiting(new ModerationCase, ['user_id' => $member->id, 'status' => 'closed']);
        waiting(new ModerationAppeal, ['case_id' => $closed->id, 'statement' => 'Please look again', 'status' => 'open'], $days);
    }
    ($this->message)(4);
    ($this->message)(6);
    $owner = staff('super_admin');
    $late = fn (): array => array_column(app(Attention::class)->for($owner), 'late', 'key');

    expect($late())->toEqual(['reports' => 2, 'appeals' => 1, 'messages' => 1]);

    $this->actingAs($owner)->put('/admin/settings', ['values' => [
        'attention.urgent_report_hours' => 12, 'attention.report_days' => 1, 'attention.appeal_days' => 5, 'attention.other_days' => 3,
    ]])->assertSessionHasNoErrors();
    expect($late())->toEqual(['reports' => 4, 'appeals' => 2, 'messages' => 2]);

    $this->put('/admin/settings', ['values' => ['attention.other_days' => 0]])->assertSessionHasErrors();
});
