<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Actions\NameChanges;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PersonTitle;

it('takes a title out of a typed name', function (string $given, ?string $family, ?string $title, string $newGiven, ?string $newFamily) {
    expect(PersonTitle::split($given, $family))->toBe(['title' => $title, 'given' => $newGiven, 'family' => $newFamily]);
})->with([
    ['Dr. Ada', 'Lovelace', 'Dr.', 'Ada', 'Lovelace'],
    ['dr Ada', 'Lovelace', 'Dr.', 'Ada', 'Lovelace'],
    ['Prof.Dr. Ada', null, 'Prof. Dr.', 'Ada', null],
    ['Assoc. Prof. Ada', 'Lovelace', 'Assoc. Prof.', 'Ada', 'Lovelace'],
    ['Assistant Professor Dr Ada', 'Lovelace', 'Asst. Prof. Dr.', 'Ada', 'Lovelace'],
    ['Mrs. Ada', 'Lovelace', null, 'Ada', 'Lovelace'],
    ['Dr.', 'Ada Lovelace', 'Dr.', 'Ada', 'Lovelace'],
    ['Dr', 'Lovelace', 'Dr.', 'Lovelace', null],
    ['Dr.', null, null, 'Dr.', null],
    ['Drew', 'Mason', null, 'Drew', 'Mason'],
    ['Md', 'Rahman', null, 'Md', 'Rahman'],
    ['Ada ', ' Lovelace', null, 'Ada', 'Lovelace'],
]);

it('offers every title that it can recognize', function () {
    foreach (PersonTitle::OPTIONS as $title) {
        expect(PersonTitle::split($title.' Ada', null)['title'])->toBe($title);
    }
});

it('shows the chosen title on the profile and in lists, but not in the name itself', function () {
    $user = member([], ['given_name' => 'Ada', 'family_name' => 'Lovelace', 'display_name' => 'Ada Lovelace']);
    $this->actingAs($user)->put('/app/profile/basics', ['title' => 'Prof. Dr.'])->assertSessionHasNoErrors();
    $this->put('/app/profile/basics', ['title' => 'King'])->assertSessionHasErrors('title');
    auth()->logout();

    $profile = profileOf($user)->fresh();
    $this->get('/profile/'.$profile->username)->assertOk()->assertSee('Prof. Dr. Ada Lovelace</h1>', false);
    expect($profile->display_name)->toBe('Ada Lovelace')->and($profile->titledName())->toBe('Prof. Dr. Ada Lovelace');
});

it('keeps titles out of requested names', function () {
    $user = member();
    $change = app(NameChanges::class)->request($user, ['given_name' => 'Dr. Grace', 'family_name' => 'Hopper', 'reason' => 'Marriage']);
    expect($change->fullName())->toBe('Grace Hopper');
});

it('moves titles of existing members, and leaves other names alone', function () {
    $doctor = member(['name' => 'Dr. Ada Lovelace'], ['given_name' => 'Dr. Ada', 'family_name' => 'Lovelace', 'display_name' => 'Dr. Ada Lovelace']);
    $plain = member(['name' => 'Drew  Mason'], ['given_name' => 'Drew', 'family_name' => 'Mason', 'display_name' => 'Drew Mason']);
    $address = profileOf($doctor)->username;

    $migration = require base_path('modules/Profiles/Database/Migrations/2026_12_31_000100_add_title_to_individual_profiles.php');
    $migration->down();
    expect(Schema::hasColumn('individual_profiles', 'title'))->toBeFalse();
    $migration->up();

    $row = DB::table('individual_profiles')->where('user_id', $doctor->id)->first();
    expect([$row->title, $row->given_name, $row->family_name, $row->display_name, $row->username])->toBe(['Dr.', 'Ada', 'Lovelace', 'Ada Lovelace', $address])
        ->and(User::query()->find($doctor->id)->name)->toBe('Ada Lovelace')
        ->and(User::query()->find($plain->id)->name)->toBe('Drew  Mason');
});
