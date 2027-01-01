<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Profiles\Listeners\CreateProfileForNewMember;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileContact;
use Modules\Profiles\Support\PhoneNumber;
use Modules\Profiles\Support\ProfileSetup;

it('opens the setup steps once for a new member, and never for others', function () {
    $old = member();
    $this->actingAs($old)->get('/app')->assertOk();

    $new = member();
    IndividualProfile::query()->where('user_id', $new->id)->forceDelete();
    app(CreateProfileForNewMember::class)->handle(new IndividualRegistered($new, 'Maya', 'Okoro', 'NG'));

    $this->actingAs($new)->get('/app')->assertRedirect('/app/profile/setup');
    $this->get('/app')->assertOk();
});

it('shows every step and ticks the ones that are complete', function () {
    $user = member();
    foreach (array_keys(ProfileSetup::STEPS) as $step) {
        $this->actingAs($user)->get("/app/profile/setup/{$step}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('App/Profile/Setup')->where('step', $step)->has('sections', count(ProfileSetup::STEPS[$step]['sections'])));
    }
    $this->get('/app/profile/setup/unknown')->assertNotFound();

    $done = fn () => collect($this->get('/app/profile/setup')->inertiaProps('steps'))->where('done', true)->pluck('key')->all();
    expect($done())->toBe([]);
    $this->put('/app/profile/interests', ['interests' => ['Graph theory']])->assertSessionHasNoErrors();
    expect($done())->toBe(['field']);
});

it('asks visitors to sign in first', function () {
    $this->get('/app/profile/setup')->assertRedirect('/login');
    $this->get('/app/profile/cities?country=NL&q=le')->assertRedirect('/login');
});

it('lists the pages around the profile on the left, with the number of own entries', function () {
    $user = member();
    $other = member();
    foreach ([$user, $other, $other] as $who) {
        $this->actingAs($who)->post('/app/profile/projects', ['title' => 'A project'])->assertSessionHasNoErrors();
    }
    $nav = collect($this->actingAs($user)->get('/app/profile/publications')->inertiaProps('profileNav'));
    expect($nav->pluck('label')->all())->toBe(['Profile', 'Publications', 'Visibility', 'Verification'])
        ->and(collect($nav[1]['items'])->firstWhere('href', '/app/profile/publications#projects')['count'])->toBe(1);
});

it('suggests a country only when the profile has none', function () {
    $user = member([], ['country_code' => null]);
    $this->actingAs($user)->get('/app/profile/panel/about', ['CF-IPCountry' => 'IN'])->assertInertia(fn (AssertableInertia $p) => $p->where('suggestedCountry', 'IN'));
    $this->get('/app/profile/panel/about', ['CF-IPCountry' => 'XX'])->assertInertia(fn (AssertableInertia $p) => $p->where('suggestedCountry', null));
    $this->actingAs(member())->get('/app/profile/panel/about', ['CF-IPCountry' => 'IN'])->assertInertia(fn (AssertableInertia $p) => $p->where('suggestedCountry', null));
});

it('suggests cities of the chosen country, the most common first', function () {
    foreach ([['NL', 'Leiden', 'active'], ['NL', 'Leiden', 'active'], ['NL', 'Leeuwarden', 'active'], ['NL', 'Lelystad', 'withdrawn'], ['BE', 'Leuven', 'active']] as $i => [$country, $city, $status]) {
        DB::table('ror_records')->insert(['ror_id' => 'https://ror.org/0test000'.$i, 'status' => $status, 'name' => 'Test '.$i, 'names_search' => 'test', 'types' => '[]',
            'country_code' => $country, 'city' => $city, 'domains' => '[]', 'links' => '[]', 'relationships' => '[]', 'record_hash' => str_repeat('a', 64)]);
    }
    $this->actingAs(member());
    $this->getJson('/app/profile/cities?country=NL&q=le')->assertExactJson(['Leiden', 'Leeuwarden']);
    $this->getJson('/app/profile/cities?country=NL&q=%25%25')->assertExactJson([]);
    $this->getJson('/app/profile/cities?country=NL&q=l')->assertExactJson([]);
    $this->getJson('/app/profile/cities?q[]=x')->assertExactJson([]);
});

it('keeps phone numbers in one international form', function (string $typed, ?string $stored) {
    $this->actingAs(member([], ['country_code' => 'IN']))->post('/app/profile/contact', ['type' => 'phone', 'value' => $typed]);
    expect(ProfileContact::query()->first()?->value)->toBe($stored);
})->with([
    ['+44 20 7946 0958', '+442079460958'],
    ['098765 43210', '+919876543210'],
    ['0091 98765-43210', '+919876543210'],
    ['12345', null],
    ['call me', null],
]);

it('shows phone numbers with spaces, and old entries as typed', function () {
    expect(PhoneNumber::display('+442079460958'))->toBe('+44 20 7946 0958')->and(PhoneNumber::display('ext. 12'))->toBe('ext. 12');
});

it('checks e-mail addresses and leaves office addresses alone', function () {
    $this->actingAs(member());
    $this->post('/app/profile/contact', ['type' => 'email', 'value' => 'not an address'])->assertSessionHasErrors('value');
    $this->post('/app/profile/contact', ['type' => 'email', 'value' => ' ada@example.org '])->assertSessionHasNoErrors();
    $this->post('/app/profile/contact', ['type' => 'office', 'value' => 'Room 2.14'])->assertSessionHasNoErrors();
    expect(ProfileContact::query()->orderBy('id')->get()->pluck('value')->all())->toBe(['ada@example.org', 'Room 2.14']);
});
