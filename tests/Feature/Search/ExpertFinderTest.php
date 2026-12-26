<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Search\Support\Regions;
use Symfony\Component\Intl\Countries;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->person = function (string $name, array $choices = [], array $profile = []): User {
        $user = issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null] + $profile);
        $this->actingAs($user)->put('/app/settings/privacy', $choices + ['indexing_opt_in' => false, 'show_in_directories' => true])->assertSessionHasNoErrors()->assertRedirect();

        return $user->fresh();
    };
    $this->reader = issuedMember([], ['display_name' => 'Reader', 'given_name' => 'Reader', 'family_name' => null]);
    $this->see = function (string $query, array $names, array $hidden = []) {
        str_contains($query, 'q=') && commitForSearch();
        $page = $this->actingAs($this->reader)->get('/experts'.$query)->assertOk();
        array_map(fn ($n) => $page->assertSee($n), $names);
        array_map(fn ($n) => $page->assertDontSee($n), $hidden);

        return $page;
    };
});

it('lists only members who chose it', function () {
    ($this->person)('Rita Reviewer', ['open_to_review' => true]);
    ($this->person)('Edgar Expert', ['open_to_expert_requests' => true]);
    ($this->person)('Nora Neither');

    ($this->see)('', ['Rita Reviewer', 'Edgar Expert', '2 members', 'Open to: peer review', 'We have not checked their experience', 'noindex'], ['Nora Neither']);
    ($this->see)('?for=open_to_review', ['Rita Reviewer'], ['Edgar Expert']);
    ($this->see)('?for=open_to_expert_requests', ['Edgar Expert'], ['Rita Reviewer']);
    ($this->see)('?for=show_in_directories', ['Nobody matches'], ['Rita Reviewer', 'Nora Neither']);
});

it('is only for signed-in members with a confirmed address', function () {
    $rita = ($this->person)('Rita Reviewer', ['open_to_review' => true]);
    auth()->logout();
    $this->get('/experts')->assertRedirect('/login');
    $this->get('/')->assertDontSee('/experts', false);
    $this->get('/researchers')->assertDontSee('peer review');
    $this->get(profileOf($rita)->publicUrl())->assertOk()->assertDontSee('peer review')->assertDontSee('open_to_review');
    expect(DB::table('search_facets')->join('search_documents', 'search_documents.id', '=', 'search_document_id')->where('facet', 'open_to')->pluck('audience')->unique()->all())->toBe(['members']);

    $this->actingAs(member(['email_verified_at' => null]))->get('/experts')->assertRedirect();
    $this->actingAs($this->reader)->get('/about')->assertSee('/experts', false);
});

it('drops a member at once who changes their mind, leaves the directories or hides the profile', function (Closure $change) {
    $rita = ($this->person)('Rita Reviewer', ['open_to_review' => true]);
    ($this->see)('', ['Rita Reviewer']);
    $this->actingAs($rita);
    $change->call($this, $rita);
    ($this->see)('', [], ['Rita Reviewer']);
})->with([
    'changed their mind' => [fn (User $u) => $this->put('/app/settings/privacy', ['indexing_opt_in' => false, 'show_in_directories' => true, 'open_to_review' => false])->assertSessionHasNoErrors()],
    'left the directories' => [fn (User $u) => $this->put('/app/settings/privacy', ['indexing_opt_in' => false, 'show_in_directories' => false])->assertSessionHasNoErrors()],
    'private profile' => [fn (User $u) => profileOf($u)->update(['visibility' => 'private'])],
]);

it('filters by subject, institution, region and text, together', function () {
    $topic = SubjectArea::query()->with('parent.parent')->where('level', SubjectArea::TOPIC)->firstOrFail();
    $org = organization(['official_name' => 'Filter University', 'slug' => 'filter-university']);
    $a = ($this->person)('Asta Match', ['open_to_review' => true], ['country_code' => 'IN']);
    ($this->person)('Bea Other', ['open_to_review' => true], ['country_code' => 'BR']);
    $work = new OrganizationAffiliation(['position_title' => 'Fellow', 'organization_id' => $org->id, 'is_current' => true]);
    $work->user_id = $a->id;
    $work->save();
    $this->actingAs($a)->put('/app/profile/subjects', ['subjects' => [$topic->slug]])->assertRedirect();
    Cache::flush();
    $field = $topic->parent->parent->slug;

    foreach (["?subject={$topic->slug}", "?subject={$field}", '?institution=filter-university', '?region=asia', '?q=asta', "?q=match&for=open_to_review&subject={$field}&institution=filter-university&region=asia"] as $query) {
        ($this->see)($query, ['Asta Match', '1 member found', 'Latin America and the Caribbean', 'Filter University'], ['Bea Other']);
    }
    ($this->see)('?region=atlantis', ['Nobody matches'], ['Asta Match']);
});

it('puts every country in exactly one region', function () {
    $codes = collect(config('regions'))->pluck('countries')->flatten();
    expect($codes->duplicates()->all())->toBe([])
        ->and($codes->diff([...Countries::getCountryCodes(), 'XK'])->values()->all())->toBe([])
        ->and(collect(Countries::getCountryCodes())->diff($codes)->values()->all())->toBe(['AQ']) // Antarctica
        ->and(Regions::of('IN'))->toBe('asia')->and(Regions::of(null))->toBeNull();
});

it('keeps the choices when another client does not send them', function () {
    $rita = ($this->person)('Rita Reviewer', ['open_to_review' => true]);
    $this->actingAs($rita)->put('/app/settings/privacy', ['indexing_opt_in' => false, 'show_in_directories' => true])->assertSessionHasNoErrors();
    expect($rita->fresh()->preferences->open_to_review)->toBeTrue();
});
