<?php

use Modules\Organizations\Models\OrganizationClaim;

/*
| Opens every member-area and admin page to catch missing Vue components,
| broken props or server errors. assertInertia also checks the page file exists.
*/

it('renders every member-area page', function (string $url, string $component) {
    $user = staff('super_admin');
    $org = organization([], $user);
    $url = str_replace('{org}', $org->ulid, $url);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/app', 'App/Dashboard'],
    ['/app/profile', 'App/Profile/Edit'],
    ['/app/profile/affiliations', 'App/Profile/Section'],
    ['/app/profile/experience', 'App/Profile/Section'],
    ['/app/profile/qualifications', 'App/Profile/Section'],
    ['/app/profile/certifications', 'App/Profile/Section'],
    ['/app/profile/awards', 'App/Profile/Section'],
    ['/app/profile/memberships', 'App/Profile/Section'],
    ['/app/profile/links', 'App/Profile/Section'],
    ['/app/profile/contact', 'App/Profile/Section'],
    ['/app/settings/security', 'App/Settings/Security'],
    ['/app/settings/privacy', 'App/Settings/Privacy'],
    ['/app/organizations', 'App/Organizations/Index'],
    ['/app/organizations/propose', 'App/Organizations/Propose'],
    ['/app/org/{org}', 'App/Org/Workspace'],
]);

it('renders every admin page', function (string $url, string $component) {
    $admin = staff('super_admin');
    $member = member();
    $this->actingAs($member)->post('/app/organizations', [
        'official_name' => 'Pending Institute', 'organization_type_id' => 1, 'country_code' => 'FR', 'claimant_position' => 'Director', 'authority_confirmed' => true,
    ]);
    expect(OrganizationClaim::query()->count())->toBe(1);
    $url = str_replace('{member}', $member->ulid, $url);

    $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/admin', 'Admin/Dashboard'],
    ['/admin/members', 'Admin/Members/Index'],
    ['/admin/members?q=Ada&status=active', 'Admin/Members/Index'],
    ['/admin/members/{member}', 'Admin/Members/Show'],
    ['/admin/organizations', 'Admin/Organizations/Index'],
    ['/admin/settings', 'Admin/Settings'],
    ['/admin/audit', 'Admin/Audit'],
]);

it('asks for the password before showing security settings', function () {
    $this->actingAs(member())->get('/app/settings/security')->assertRedirect('/user/confirm-password');
    $this->get('/user/confirm-password')->assertOk()->assertSee('Confirm your password');
});
