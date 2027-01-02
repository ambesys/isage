<?php

use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\UserConsent;
use Modules\Leads\Models\InvitedMember;

beforeEach(function () {
    $this->invite = function ($by, array $user = [], int $score = 80, int $daysAgo = 0) {
        $new = member($user);
        profileOf($new)->forceFill(['completeness_score' => $score])->save();
        InvitedMember::query()->forceCreate(['user_id' => $new->id, 'invited_by' => $by->id, 'created_at' => now()->subDays($daysAgo)]);
    };
});

it('tells staff how many real members each link brought, and whether we may name the inviter', function () {
    [$ada, $ben, $cy] = [member(['name' => 'Ada A']), member(['name' => 'Ben B']), member(['name' => 'Cy C'])];
    ($this->invite)($ada);
    ($this->invite)($ada, daysAgo: 60);
    ($this->invite)($ben, score: 10);
    ($this->invite)($ben, ['email_verified_at' => null]);
    ($this->invite)($cy, ['status' => 'suspended']);
    $this->actingAs($ada)->put('/app/settings/privacy', ['thank_publicly' => true])->assertSessionHasNoErrors();
    $this->put('/app/settings/privacy', ['accepts_connection_requests' => false]);
    expect($ada->preferences()->sole()->thank_publicly)->toBeTrue()
        ->and(UserConsent::query()->where('user_id', $ada->id)->where('consent_type', 'public_thanks')->count())->toBe(1);

    $row = fn (string $name, int $joined, int $started, bool $may) => fn ($m) => collect($m)->only(['name', 'joined', 'started', 'may_thank'])->all() === ['name' => $name, 'joined' => $joined, 'started' => $started, 'may_thank' => $may];
    $this->actingAs(staff('super_admin'))->get('/admin/leads/by-members')->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Leads/ByMembers')
        ->has('members.data', 2)->where('members.data.0', $row('Ada A', 2, 2, true))->where('members.data.1', $row('Ben B', 1, 0, false)));
    $this->get('/admin/leads/by-members?days=30')->assertInertia(fn (AssertableInertia $p) => $p->where('members.data.0', $row('Ada A', 1, 1, true)));
    $this->get('/admin/leads/by-members?days=7')->assertSessionHasErrors('days');
});

it('is for Super Administrators only', function () {
    $this->actingAs(staff('content_moderator'))->get('/admin/leads/by-members')->assertForbidden();
    $this->actingAs(member())->get('/admin/leads/by-members')->assertNotFound();
});
