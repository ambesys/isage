<?php

use Illuminate\Http\UploadedFile;
use Modules\Membership\Actions\IssueMembership;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Verification\Models\VerificationRequest;

/*
| Opens every member-area and admin page to catch missing Vue components,
| broken props or server errors. assertInertia also checks the page file exists.
*/

it('renders every member-area page', function (string $url, string $component) {
    $user = staff('super_admin');
    $org = organization([], $user);
    $degree = tap((new AcademicQualification)->forceFill(['user_id' => $user->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD']))->save();
    $this->actingAs($user)->post('/app/verification', ['claim_type' => 'degree', 'target' => $degree->ulid, 'files' => [UploadedFile::fake()->createWithContent('d.pdf', "%PDF-1.4\n%%EOF")]]);
    $request = VerificationRequest::query()->firstOrFail();
    $url = str_replace(['{org}', '{request}'], [$org->ulid, $request->ulid], $url);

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
    ['/app/publications', 'App/Publications/Index'],
    ['/app/organizations', 'App/Organizations/Index'],
    ['/admin/seo', 'Admin/Seo'],
    ['/app/organizations/propose', 'App/Organizations/Propose'],
    ['/app/org/{org}', 'App/Org/Workspace'],
    ['/app/membership', 'App/Membership/Show'],
    ['/app/org/{org}/membership', 'App/Membership/Show'],
    ['/app/notifications', 'App/Notifications/Index'],
    ['/app/settings/notifications', 'App/Settings/Notifications'],
    ['/app/settings/data', 'App/Settings/Data'],
    ['/app/verification', 'App/Verification/Index'],
    ['/app/verification/new', 'App/Verification/Create'],
    ['/app/verification/{request}', 'App/Verification/Show'],
    ['/app/org/{org}/affiliations', 'App/Org/Affiliations'],
]);

it('renders every admin page', function (string $url, string $component) {
    $admin = staff('super_admin');
    $member = member();
    $this->actingAs($member)->post('/app/organizations', [
        'official_name' => 'Pending Institute', 'organization_type_id' => OrganizationType::query()->where('code', 'university')->value('id'), 'country_code' => 'FR', 'claimant_position' => 'Director', 'authority_confirmed' => true,
    ]);
    expect(OrganizationClaim::query()->count())->toBe(1);
    $membership = app(IssueMembership::class)->forUser($member);
    $request = VerificationRequest::query()->firstOrFail(); // opened by the organization proposal
    $url = str_replace(['{member}', '{membership}', '{request}'], [$member->ulid, $membership->ulid, $request->ulid], $url);

    $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/admin', 'Admin/Dashboard'],
    ['/admin/members', 'Admin/Members/Index'],
    ['/admin/members?q=Ada&status=active', 'Admin/Members/Index'],
    ['/admin/members/{member}', 'Admin/Members/Show'],
    ['/admin/organizations', 'Admin/Organizations/Index'],
    ['/admin/publications', 'Admin/Publications/Reports'],
    ['/admin/settings', 'Admin/Settings'],
    ['/admin/audit', 'Admin/Audit'],
    ['/admin/memberships', 'Admin/Memberships/Index'],
    ['/admin/memberships?q=NET&status=active', 'Admin/Memberships/Index'],
    ['/admin/memberships/{membership}', 'Admin/Memberships/Show'],
    ['/admin/certificate-templates', 'Admin/Memberships/Templates'],
    ['/admin/verification', 'Admin/Verification/Index'],
    ['/admin/verification?status=decided&kind=organization&assigned=none', 'Admin/Verification/Index'],
    ['/admin/verification/{request}', 'Admin/Verification/Show'],
    ['/admin/verification/reason-codes', 'Admin/Verification/ReasonCodes'],
]);

it('asks for the password before showing security settings', function () {
    $this->actingAs(member())->get('/app/settings/security')->assertRedirect('/user/confirm-password');
    $this->get('/user/confirm-password')->assertOk()->assertSee('Confirm your password');
});
