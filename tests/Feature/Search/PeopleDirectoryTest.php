<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Platform\Services\Settings;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Services\ProfileSubjects;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->role = function (User $user, string ...$codes): User {
        $ids = AcademicRole::query()->whereIn('code', $codes)->pluck('id', 'code');
        $user->academicRoles()->sync(collect($codes)->mapWithKeys(fn ($c, $i) => [$ids[$c] => ['is_primary' => $i === 0]])->all());
        AcademicRolesChanged::dispatch($user->fresh());

        return $user->fresh();
    };
    $this->person = fn (string $name, string $role, array $profile = []) => ($this->role)(issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null] + $profile), $role);
    $this->see = function (string $url, array $names, array $hidden = [], ?User $as = null) {
        if (str_contains($url, 'q=')) {
            commitForSearch(); // only text needs it, and it makes the next test slow
        }
        $as ? $this->actingAs($as) : auth()->logout();
        $page = $this->get($url)->assertOk();
        foreach ($names as $n) {
            $page->assertSee($n);
        }
        foreach ($hidden as $n) {
            $page->assertDontSee($n);
        }

        return $page;
    };
});

it('lists each member in the directory of their roles', function () {
    ($this->person)('Rosa Research', 'phd_scholar');
    ($this->person)('Edda Educator', 'lecturer');
    ($this->role)(($this->person)('Bodil Both', 'lecturer'), 'lecturer', 'research_scientist');
    ($this->person)('Ulla Undergrad', 'undergraduate_student');

    ($this->see)('/researchers', ['Rosa Research', 'Bodil Both', '2 members'], ['Edda Educator', 'Ulla Undergrad']);
    ($this->see)('/educators', ['Edda Educator', 'Bodil Both', '2 members'], ['Rosa Research', 'Ulla Undergrad']);
});

it('is never offered to search engines, because it lists members who opted out of them', function () {
    foreach (['/researchers', '/educators', '/researchers?country=IN', '/researchers?page=2'] as $url) {
        $this->get($url)->assertOk()->assertViewHas('results')->assertSee('<meta name="robots" content="noindex', false);
    }
});

it('shows members-only profiles and details to signed-in members only', function () {
    $open = ($this->person)('Olga Open', 'phd_scholar');
    ($this->person)('Mona Members', 'phd_scholar', ['visibility' => 'members']);
    ($this->person)('Pia Private', 'phd_scholar', ['visibility' => 'private']);
    $work = new OrganizationAffiliation(['position_title' => 'Fellow', 'organization_name_text' => 'Hidden Workplace', 'is_current' => true]);
    $work->user_id = $open->id;
    $work->save();
    $this->actingAs($open)->put('/app/profile/visibility', ['sections' => ['affiliations' => 'members']])->assertRedirect();
    $reader = issuedMember();

    ($this->see)('/researchers', ['Olga Open', '1 member'], ['Mona Members', 'Pia Private', 'Hidden Workplace']);
    ($this->see)('/researchers', ['Olga Open', 'Mona Members', 'Hidden Workplace', '2 members'], ['Pia Private'], $reader);
    ($this->see)('/researchers?q=Hidden+Workplace', ['Nobody matches'], ['Olga Open']);
});

it('leaves out members who hide their roles or opted out', function () {
    $a = ($this->person)('Anna Absent', 'phd_scholar');
    $b = ($this->person)('Berta Backstage', 'phd_scholar');
    $this->actingAs($a)->put('/app/settings/privacy', ['indexing_opt_in' => true, 'show_in_directories' => false])->assertRedirect();
    $this->actingAs($b)->put('/app/profile/visibility', ['sections' => ['roles' => 'private']])->assertRedirect();

    ($this->see)('/researchers', ['Nothing is listed'], ['Anna Absent', 'Berta Backstage']);
});

it('filters by role, subject, institution, country and text, together', function () {
    $topic = SubjectArea::query()->with('parent.parent')->where('level', SubjectArea::TOPIC)->firstOrFail();
    $org = organization(['official_name' => 'Filter University', 'slug' => 'filter-university']);
    $a = ($this->person)('Asta Match', 'phd_scholar', ['country_code' => 'IN']);
    ($this->person)('Bea Other', 'research_scientist', ['country_code' => 'NL']);
    $work = new OrganizationAffiliation(['position_title' => 'Fellow', 'organization_id' => $org->id, 'is_current' => true]);
    $work->user_id = $a->id;
    $work->save();
    $this->actingAs($a)->put('/app/profile/subjects', ['subjects' => [$topic->slug]])->assertRedirect();
    expect(ProfileSubjects::for($a->id))->toHaveCount(1);
    $field = $topic->parent->parent->slug;

    foreach (['role=phd_scholar', "subject={$topic->slug}", "subject={$field}", 'institution=filter-university', 'country=in', 'q=asta', "q=match&role=phd_scholar&subject={$field}&institution=filter-university&country=IN"] as $query) {
        ($this->see)('/researchers?'.$query, ['Asta Match', '1 member found', 'Clear all filters'], ['Bea Other']);
    }
    ($this->see)('/researchers?q=asta&country=NL', ['Nobody matches'], ['Asta Match', 'Bea Other']);
    ($this->see)("/researchers?subject={$topic->slug}&country=IN&page=1", [])->assertViewHas('pageTitle', "Researchers: {$topic->name}, India");
});

it('links the workplace and the subjects of each member', function () {
    $ada = ($this->person)('Ada', 'phd_scholar');
    $org = organization(['official_name' => 'Linked Institute', 'slug' => 'linked-institute']);
    (new OrganizationAffiliation)->forceFill(['user_id' => $ada->id, 'position_title' => 'Fellow', 'organization_id' => $org->id, 'is_current' => true])->save();
    $subject = SubjectArea::query()->where('level', SubjectArea::FIELD)->firstOrFail();
    ProfileSubjects::save($ada->id, [$subject->slug]);

    $this->get('/members')->assertOk()->assertSee('href="'.route('organizations.show', 'linked-institute').'"', false)
        ->assertSee('href="'.route('directory.members').'?subject='.$subject->slug.'"', false)
        ->assertSee('id="d-form"', false)->assertSee('name="country" form="d-form"', false);
    $org->forceFill(['status' => 'pending'])->save();
    $this->get('/members')->assertDontSee('href="'.route('organizations.show', 'linked-institute').'"', false);
});

it('finds nobody for a value that does not exist, instead of everybody', function (string $query) {
    ($this->person)('Asta Match', 'phd_scholar');

    ($this->see)('/researchers?'.$query, ['Nobody matches'], ['Asta Match']);
})->with(['role=professor', 'role=nonsense', 'subject=nonsense', 'institution=nonsense', 'country=XX', 'country=India', 'q=%25']);

it('ignores malformed input', function () {
    ($this->person)('Asta Match', 'phd_scholar');

    ($this->see)('/researchers?q[]=x&role[a]=b&page=-5&country[]=IN', ['Asta Match']);
    ($this->see)('/researchers?q='.urlencode('<script>alert(1)</script>'), ['Nobody matches'])->assertDontSee('<script>alert(1)', false);
});

it('shows the size of a filter only from the minimum', function () {
    foreach (range(1, 3) as $i) {
        ($this->person)("India {$i}", 'phd_scholar', ['country_code' => 'IN']);
    }
    ($this->person)('Dutch', 'phd_scholar', ['country_code' => 'NL']);
    app(Settings::class)->set(['search.min_filter_count' => 3]);

    ($this->see)('/researchers', ['India (3)'], ['Netherlands ('])->assertSee('>Netherlands<', false)->assertDontSee('>France<', false);
});

it('pages through the list and keeps the filters', function () {
    foreach (range(10, 35) as $i) {
        ($this->person)("Person {$i}", 'phd_scholar', ['country_code' => 'IN']);
    }
    ($this->see)('/researchers?country=IN', ['Person 10', 'Person 33', 'Page 1 of 2', 'country=IN&page=2'], ['Person 34']);
    ($this->see)('/researchers?country=IN&page=2', ['Person 34', 'Person 35', 'Page 2 of 2'], ['Person 33']);
    ($this->see)('/researchers?country=IN&page=9', ['This page is empty']);
});

it('shows nothing of a member who just became private, even from an outdated copy', function () {
    $a = ($this->person)('Anna Absent', 'phd_scholar');
    Queue::fake();
    DB::table('individual_profiles')->where('user_id', $a->id)->update(['visibility' => 'private']);

    ($this->see)('/researchers', [], ['Anna Absent']);
});

it('has one address per person and links to the directories', function () {
    $this->get('/researchers/ada-lovelace')->assertRedirect('/profile/ada-lovelace')->assertStatus(301);
    $this->get('/')->assertSee('/researchers')->assertSee('/educators');
});

it('slows down visitors who copy the list', function () {
    foreach (range(1, 60) as $i) {
        $this->get('/researchers')->assertOk();
    }
    $this->get('/educators')->assertTooManyRequests();
});
