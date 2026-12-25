<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Profiles\Models\OrganizationAffiliation;

beforeEach(function () {
    $this->user = member();
    $this->profile = profileOf($this->user);
});

it('renders the profile editor', function () {
    $this->actingAs($this->user)->get('/app/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('App/Profile/Edit')->where('profile.username', $this->profile->username)->has('sections', 11));
});

it('updates basic information and recomputes completeness', function () {
    $this->actingAs($this->user)->put('/app/profile/basics', [
        'given_name' => 'Ada', 'family_name' => 'King', 'headline' => 'Mathematician', 'bio' => str_repeat('Analytical engines. ', 10),
        'country_code' => 'GB', 'city' => 'London', 'visibility' => 'public',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $profile = $this->profile->fresh();
    expect($profile->display_name)->toBe('Ada King')
        ->and($profile->completeness_score)->toBeGreaterThan(0)
        ->and($this->user->fresh()->name)->toBe('Ada King');
});

it('requires the primary role to be one of the selected roles', function () {
    $this->actingAs($this->user)->put('/app/profile/roles', ['roles' => ['lecturer'], 'primary' => 'professor'])->assertSessionHasErrors('primary');
    $this->actingAs($this->user)->put('/app/profile/roles', ['roles' => ['lecturer', 'journal_editor'], 'primary' => 'journal_editor'])->assertSessionHasNoErrors();

    expect($this->user->fresh()->primaryRole()->code)->toBe('journal_editor');
});

it('stores research interests as normalised shared terms', function () {
    $this->actingAs($this->user)->put('/app/profile/interests', ['interests' => ['Machine Learning', 'Catalysis']])->assertSessionHasNoErrors();
    $other = member();
    $this->actingAs($other)->put('/app/profile/interests', ['interests' => ['machine learning']]);

    expect(DB::table('research_interests')->where('slug', 'machine-learning')->count())->toBe(1);
    $this->get('/profile/'.$this->profile->username)->assertSee('Catalysis');
});

it('changes the username and permanently redirects the old address', function () {
    $old = $this->profile->username;
    $this->actingAs($this->user)->put('/app/profile/username', ['username' => 'ada-lovelace'])->assertSessionHasNoErrors();

    $this->get('/profile/'.$old)->assertStatus(301)->assertRedirect('/profile/ada-lovelace');

    // The released username cannot be taken by someone else (would hijack the redirect).
    $this->actingAs(member())->put('/app/profile/username', ['username' => $old])->assertSessionHasErrors('username');
});

it('rejects reserved and malformed usernames', function (string $username) {
    $this->actingAs($this->user)->put('/app/profile/username', ['username' => $username])->assertSessionHasErrors('username');
})->with(['admin', 'verify', 'Ada', 'ada_lovelace', '-ada', 'a']);

it('limits username changes to two per year', function () {
    foreach (['ada-one', 'ada-two'] as $name) {
        $this->actingAs($this->user)->put('/app/profile/username', ['username' => $name])->assertSessionHasNoErrors();
    }
    $this->actingAs($this->user)->put('/app/profile/username', ['username' => 'ada-three'])->assertSessionHasErrors('username');
});

it('adds an affiliation linked to an organization on the platform', function () {
    $org = organization();

    $this->actingAs($this->user)->post('/app/profile/affiliations', [
        'organization' => ['ulid' => $org->ulid, 'name' => $org->official_name],
        'position_title' => 'Lecturer', 'start_date' => '2020-09', 'is_current' => true,
    ])->assertSessionHasNoErrors();

    $item = OrganizationAffiliation::query()->where('user_id', $this->user->id)->firstOrFail();
    expect($item->organization_id)->toBe($org->id)
        ->and($item->organization_name_text)->toBeNull()
        ->and($item->start_date->format('Y-m-d'))->toBe('2020-09-01');

    $this->get('/profile/'.$this->profile->username)->assertSee('/organization/'.$org->slug, false);
});

it('never links to a pending organization even if its ULID is submitted', function () {
    $pending = organization(['status' => 'pending']);

    $this->actingAs($this->user)->post('/app/profile/affiliations', [
        'organization' => ['ulid' => $pending->ulid, 'name' => 'Some name'], 'position_title' => 'Lecturer',
    ]);

    $item = OrganizationAffiliation::query()->where('user_id', $this->user->id)->firstOrFail();
    expect($item->organization_id)->toBeNull()->and($item->organization_name_text)->toBe('Some name');
});

it('validates section entries from the schema', function () {
    $this->actingAs($this->user)->post('/app/profile/qualifications', ['degree_level' => 'wizardry'])
        ->assertSessionHasErrors(['degree_level', 'degree_name', 'institution']);
    $this->actingAs($this->user)->post('/app/profile/links', ['type' => 'website', 'value' => 'javascript:alert(1)', 'visibility' => 'public'])
        ->assertSessionHasErrors('value');
});

it("cannot read, edit or delete another member's entries", function () {
    $other = member();
    $item = new OrganizationAffiliation(['position_title' => 'Dean', 'organization_name_text' => 'Elsewhere']);
    $item->user_id = $other->id;
    $item->save();

    $this->actingAs($this->user)->put("/app/profile/affiliations/{$item->ulid}", ['organization' => ['name' => 'X'], 'position_title' => 'Hacked'])->assertNotFound();
    $this->actingAs($this->user)->delete("/app/profile/affiliations/{$item->ulid}")->assertNotFound();
    $this->actingAs($this->user)->delete("/app/profile/experience/{$item->ulid}")->assertNotFound();

    expect($item->fresh()->position_title)->toBe('Dean');
});

it('returns 404 for unknown sections', function () {
    $this->actingAs($this->user)->get('/app/profile/passwords')->assertNotFound();
});

it('stores profile photos re-encoded as WebP', function () {
    Storage::fake('public');

    $this->actingAs($this->user)->post('/app/profile/photo', ['photo' => fakePng()])->assertSessionHasNoErrors();

    $photo = $this->profile->fresh()->photo;
    expect($photo->mime)->toBe('image/webp')->and($photo->path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($photo->path);
});

it('rejects uploads that are not real images', function (UploadedFile $file) {
    Storage::fake('public');
    $this->actingAs($this->user)->post('/app/profile/photo', ['photo' => $file])->assertSessionHasErrors('photo');
    expect($this->profile->fresh()->photo_media_id)->toBeNull();
})->with([
    'php disguised as jpg' => fn () => UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>'),
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'pdf' => fn () => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    'too large' => fn () => UploadedFile::fake()->image('big.jpg', 800, 800)->size(5000),
]);

it('stores only country and city for people, never a region', function () {
    $this->actingAs($this->user)->put('/app/profile/basics', [
        'given_name' => 'Ada', 'country_code' => 'GB', 'region' => 'Surrey', 'city' => 'London', 'visibility' => 'public',
    ])->assertSessionHasNoErrors();

    expect($this->profile->fresh()->getAttributes())->not->toHaveKey('region')->toHaveKey('city', 'London');
});
