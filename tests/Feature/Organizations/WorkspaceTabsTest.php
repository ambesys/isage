<?php

use Inertia\Testing\AssertableInertia;
use Modules\Membership\Actions\IssueMembership;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Actions\RepresentativeConfirmation;

beforeEach(function () {
    $this->owner = member();
    $this->org = organization(['official_name' => 'Tabs University', 'city' => 'Pune'], $this->owner);
    $this->base = "/app/org/{$this->org->ulid}";
    $this->rep = function (OrgRole $role) {
        $user = member();
        OrganizationMember::query()->create(['organization_id' => $this->org->id, 'user_id' => $user->id, 'role' => $role->value, 'granted_via' => 'invitation']);

        return $user;
    };
    $this->ask = function (string $name = 'Asha Asker') {
        $user = member(['name' => $name]);
        $affiliation = tap((new OrganizationAffiliation)->forceFill(['user_id' => $user->id, 'organization_id' => $this->org->id, 'position_title' => 'Lecturer', 'is_current' => true]))->save();

        return app(RepresentativeConfirmation::class)->request($user, $affiliation->ulid);
    };
    $this->tabs = function ($user) {
        $tabs = [];
        $this->actingAs($user)->get($this->base)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$tabs) {
            $tabs = collect($p->toArray()['props']['workspace']['tabs']);
        });

        return $tabs;
    };
});

it('shows each role its own tabs, and every tab opens', function (OrgRole $role, array $expected) {
    $user = $role === OrgRole::Owner ? $this->owner : ($this->rep)($role);
    $tabs = ($this->tabs)($user);
    expect($tabs->pluck('label')->all())->toBe($expected);
    foreach ($tabs as $tab) {
        $this->get($tab['href'])->assertOk()->assertInertia(fn ($p) => $p->where('workspace.name', 'Tabs University'));
    }
})->with([
    [OrgRole::Owner, ['Overview', 'Edit page', 'Affiliation requests', 'Representatives', 'ROR updates', 'Settings']],
    [OrgRole::Admin, ['Overview', 'Edit page', 'Affiliation requests', 'Representatives', 'ROR updates', 'Settings']],
    [OrgRole::Editor, ['Overview', 'Edit page', 'Representatives', 'ROR updates', 'Settings']],
    [OrgRole::Viewer, ['Overview', 'Page details', 'Representatives', 'Settings']],
]);

it('refuses tabs that the role does not have, and everything to others', function () {
    $this->actingAs(($this->rep)(OrgRole::Viewer))->get($this->base.'/ror')->assertForbidden();
    $this->get($this->base.'/affiliations')->assertNotFound();
    $this->actingAs(($this->rep)(OrgRole::Editor))->get($this->base.'/affiliations')->assertNotFound();

    $this->actingAs(member());
    foreach (['', '/edit', '/representatives', '/ror', '/settings'] as $tab) {
        $this->get($this->base.$tab)->assertForbidden();
    }
    $this->get($this->base.'/affiliations')->assertNotFound();
});

it('counts waiting requests on the tab and lists them under To do', function () {
    ($this->ask)();
    ($this->ask)('Ben Asker');
    expect(($this->tabs)($this->owner)->firstWhere('label', 'Affiliation requests')['waiting'])->toBe(2);
    $this->get($this->base)->assertInertia(fn ($p) => $p->where('parts.affiliations.waiting', 2)->where('parts.affiliations.oldest', now()->toFormattedDateString()));
    // An editor learns nothing about the requests.
    $this->actingAs(($this->rep)(OrgRole::Editor))->get($this->base)->assertInertia(fn ($p) => $p->where('parts.affiliations', null))->assertDontSee('Asha Asker');
});

it('lists earlier decisions without naming the other representative', function () {
    $colleague = ($this->rep)(OrgRole::Admin);
    $colleague->forceFill(['name' => 'Quiet Colleague'])->save();
    [$yes, $no] = [($this->ask)(), ($this->ask)('Ben Asker')];
    $this->actingAs($colleague)->post("{$this->base}/affiliations/{$yes->ulid}/confirm", ['shown_as' => 'role'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post("{$this->base}/affiliations/{$no->ulid}/decline")->assertSessionHasNoErrors();

    $this->get($this->base.'/affiliations')->assertDontSee('Quiet Colleague')->assertInertia(fn ($p) => $p->has('pending', 0)->has('decided', 2)
        ->where('decided.0.member', 'Ben Asker')->where('decided.0.decision', 'Declined')->where('decided.0.by_me', true)->where('decided.0.now', 'The member can dispute it')
        ->where('decided.1.decision', 'Confirmed')->where('decided.1.by_me', false)->where('decided.1.now', fn ($v) => str_starts_with($v, 'Valid until')));

    // Not on the page of another organization.
    $other = organization([], $this->owner);
    $this->get("/app/org/{$other->ulid}/affiliations")->assertInertia(fn ($p) => $p->has('decided', 0));
});

it('shows the certificate and lets only owners and admins change it', function () {
    app(IssueMembership::class)->forOrganization($this->org);
    $this->actingAs($this->owner)->get($this->base.'/settings')->assertInertia(fn ($p) => $p->where('parts.membership.manage', true)->where('onlyOwner', true));
    $this->actingAs(($this->rep)(OrgRole::Editor))->get($this->base)->assertInertia(fn ($p) => $p->where('parts.membership.manage', false)->has('parts.membership.membership.public_id'));
});

it('lets a representative leave under Settings, but not the only owner', function () {
    $viewer = ($this->rep)(OrgRole::Viewer);
    $id = null;
    $this->actingAs($viewer)->get($this->base.'/settings')->assertInertia(function ($p) use (&$id) {
        $id = $p->where('onlyOwner', false)->toArray()['props']['memberId'];
    });
    $this->delete("{$this->base}/representatives/{$id}")->assertRedirect('/app/organizations');
    $this->get($this->base)->assertForbidden();
});

it('shows invitations only to those who manage them', function () {
    $this->actingAs($this->owner)->post("{$this->base}/representatives", ['email' => 'invited@example.org', 'role' => 'viewer']);
    $this->get($this->base.'/representatives')->assertInertia(fn ($p) => $p->where('invitations.0.email', 'invited@example.org'));
    $this->actingAs(($this->rep)(OrgRole::Editor))->get($this->base.'/representatives')->assertDontSee('invited@example.org')->assertInertia(fn ($p) => $p->where('canManage', false));
});

it('keeps the workspace readable, not editable, for a restricted account', function () {
    $this->owner->forceFill(['status' => 'suspended'])->save();
    expect(($this->tabs)($this->owner)->pluck('label')->all())->toBe(['Overview', 'Page details', 'Representatives', 'Settings']);
    $this->get($this->base)->assertInertia(fn ($p) => $p->where('parts.membership.manage', false)->where('parts.affiliations', null));
    $this->put($this->base, ['official_name' => 'Changed'])->assertForbidden();
});
