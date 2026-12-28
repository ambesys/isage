<?php

use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\Patent;
use Modules\Profiles\Models\Project;
use Modules\Profiles\Models\SupervisedThesis;

beforeEach(function () {
    $this->user = member();
    $this->profile = profileOf($this->user);
    $this->profile->update(['visibility' => 'public']);
    $this->public = fn () => tap($this, fn () => auth()->logout())->get('/profile/'.$this->profile->username)->assertOk();
});

it('shows a research project with its institution and page', function () {
    $org = organization();
    $this->actingAs($this->user)->post('/app/profile/projects', [
        'title' => 'Reading in rural schools', 'role' => 'Principal investigator', 'organization' => ['ulid' => $org->ulid, 'name' => $org->official_name],
        'funder' => 'Example Fund', 'start_date' => '2024-02', 'end_date' => '2025-02', 'is_current' => true, 'url' => 'https://example.edu/reading', 'description' => 'A study of reading.',
    ])->assertSessionHasNoErrors();

    expect(Project::query()->sole())->organization_id->toBe($org->id)->end_date->toBeNull();
    ($this->public)()->assertSee('Reading in rural schools')->assertSee('Principal investigator, '.$org->official_name)->assertSee('Funded by Example Fund · Feb 2024 – Present')
        ->assertSee('href="https://example.edu/reading" rel="nofollow ugc noopener"', false);
});

it('shows a patent and refuses unsafe addresses', function () {
    $data = ['title' => 'A folding shelf', 'status' => 'granted', 'number' => 'EP 0000001', 'office' => 'EPO', 'year' => 2022];
    $this->actingAs($this->user)->post('/app/profile/patents', $data + ['url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
    $this->actingAs($this->user)->post('/app/profile/patents', ['status' => 'sold'] + $data)->assertSessionHasErrors('status');
    $this->actingAs($this->user)->post('/app/profile/patents', $data)->assertSessionHasNoErrors();

    expect(Patent::query()->count())->toBe(1);
    ($this->public)()->assertSee('A folding shelf')->assertSee('EPO EP 0000001')->assertSee('Granted · 2022');
});

it('shows a guided thesis, has no place for the student, and creates nobody', function () {
    $this->actingAs($this->user)->get('/app/profile/publications')->assertInertia(fn ($p) => $p->where('sections.2.help', fn (string $help) => str_contains($help, "student's name"))
        ->where('sections.2.fields', fn ($fields) => collect($fields)->pluck('name')->every(fn (string $name) => ! str_contains($name, 'student'))));
    [$users, $profiles] = [User::query()->count(), IndividualProfile::query()->count()];

    $this->actingAs($this->user)->post('/app/profile/theses', [
        'title' => 'On libraries', 'degree_level' => 'doctorate', 'role' => 'co_supervisor', 'institution' => ['name' => 'Example University'], 'year' => 2021,
    ])->assertSessionHasNoErrors();

    expect(SupervisedThesis::query()->sole()->institution_name_text)->toBe('Example University')
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe([$users, $profiles]);
    ($this->public)()->assertSee('On libraries')->assertSee('Doctorate · Co-supervisor · 2021');
});

it('hides each section on its own', function (string $section, array $data) {
    $this->actingAs($this->user)->post("/app/profile/{$section}", $data + ['title' => 'Only for me'])->assertSessionHasNoErrors();
    ($this->public)()->assertSee('Only for me');

    DB::table('profile_section_visibility')->updateOrInsert(['profile_id' => $this->profile->id, 'section' => $section], ['visibility' => 'private']);
    ($this->public)()->assertDontSee('Only for me');
})->with([
    ['projects', []],
    ['patents', ['status' => 'applied']],
    ['theses', ['degree_level' => 'masters', 'role' => 'supervisor']],
]);
