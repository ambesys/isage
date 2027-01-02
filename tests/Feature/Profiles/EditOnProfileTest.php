<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Profiles\Support\ProfileSections;

beforeEach(function () {
    $this->user = member();
    $this->page = '/profile/'.profileOf($this->user)->username;
});

it('shows the pencils and the empty parts to the member only', function () {
    $this->get($this->page)->assertDontSee('data-edit-part', false)->assertDontSee('data-profile-edit', false);
    $this->actingAs(member())->get($this->page)->assertDontSee('data-edit-part', false)->assertDontSee('Add to your profile');
    $this->actingAs($this->user)->get($this->page)->assertOk()->assertSee('data-profile-edit', false)->assertSee('Add to your profile')
        ->assertSee('/app/profile/panel/experience?add=experience', false)->assertDontSee('/panel/contact', false)->assertSee('/app/profile/panel/about', false);
    $this->get('/app/profile/preview?as=public')->assertOk()->assertDontSee('data-edit-part', false);
});

it('opens the form of every part, in a frame of our own pages only', function () {
    $this->actingAs($this->user);
    foreach (ProfileSections::panels() as $part) {
        $response = $this->get('/app/profile/panel/'.$part)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('App/Profile/Panel')->where('part', $part));
        expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->not->toContain("frame-ancestors 'none'");
    }
    foreach (['publications', 'nonsense'] as $part) {
        $this->get('/app/profile/panel/'.$part)->assertNotFound();
    }
    $this->get('/app/settings/privacy')->assertHeader('X-Frame-Options', 'DENY');
});

it('shows the menu and the network numbers to the member only', function () {
    $friend = member();
    DB::table('follows')->insert(['follower_id' => $friend->id, 'user_id' => $this->user->id, 'created_at' => now()]);
    foreach ([null, $friend] as $other) {
        $other && $this->actingAs($other);
        $this->get($this->page)->assertOk()->assertDontSee('Manage membership')->assertDontSee('Followers');
    }
    $this->actingAs($this->user)->get($this->page)->assertSeeInOrder(['Connections', '1', 'Followers', 'Following', 'Manage membership', 'My network', 'Privacy &amp; settings', 'Help &amp; support'], false)
        ->assertViewHas('network', fn (array $n) => array_column($n, 'count') === [0, 1, 0])->assertViewHas('mine', fn (array $m) => $m['manages'] === false);
    OrganizationMember::query()->create(['organization_id' => Organization::factory()->create()->id, 'user_id' => $this->user->id, 'role' => 'owner', 'granted_via' => 'invitation']);
    $this->get($this->page)->assertViewHas('mine', fn (array $m) => $m['manages'] === true);
    $this->get('/app/profile/preview?as=public')->assertDontSee('Manage membership')->assertDontSee('Followers');
});

it('needs a signed-in member', function () {
    $this->get('/app/profile/panel/experience')->assertRedirect('/login');
});
