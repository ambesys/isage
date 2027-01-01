<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Subjects\SubjectDirectory;
use Modules\Profiles\Services\ProfilesPersonalData;

beforeEach(function () {
    $this->member = member();
    $this->save = fn (array $slugs) => $this->actingAs($this->member)->put('/app/profile/subjects', ['subjects' => $slugs]);
    $this->search = fn (string $q) => $this->actingAs($this->member)->getJson('/app/profile/subjects/search?q='.urlencode($q))->assertOk()->json();
});

it('has the whole subject tree after a migration', function () {
    expect(SubjectArea::query()->selectRaw('level, count(*) as n')->groupBy('level')->pluck('n', 'level')->all())->toEqual([1 => 4, 2 => 26, 3 => 252, 4 => 4516])
        ->and(SubjectArea::query()->where('level', '>', 1)->whereNull('parent_id')->count())->toBe(0)
        ->and(SubjectArea::query()->where('source_record_id', 'subfields/1710')->sole()->path())->toBe('Computer Science');
});

it('keeps IDs and addresses when the list is loaded again', function () {
    $before = SubjectArea::query()->orderBy('id')->pluck('slug', 'id')->all();
    $old = SubjectArea::query()->create(['level' => 4, 'name' => 'Gone', 'slug' => 'gone', 'source_record_id' => 'T0', 'parent_id' => SubjectArea::query()->where('level', 3)->value('id')]);

    $this->artisan('subjects:load')->assertSuccessful();
    expect($old->refresh()->is_active)->toBeFalse()->and(SubjectArea::query()->whereKeyNot($old->id)->orderBy('id')->pluck('slug', 'id')->all())->toBe($before);
});

it('finds subjects by every word, broad ones first', function () {
    $names = array_column(($this->search)('computer science'), 'name');
    expect($names[0])->toBe('Computer Science')->and(count($names))->toBeGreaterThan(1)
        ->and(($this->search)('%'))->toBe([])->and(($this->search)('%%%'))->toBe([])->and(($this->search)('zzzzqq'))->toBe([]);
});

it('saves up to five subjects in order and shows them on the profile', function () {
    $slugs = SubjectArea::query()->where('level', 3)->limit(6)->pluck('slug')->all();
    ($this->save)($slugs)->assertSessionHasErrors('subjects');
    ($this->save)([$slugs[2], $slugs[0]])->assertSessionHasNoErrors();

    $this->get('/app/profile/panel/subjects')->assertInertia(fn (AssertableInertia $p) => $p->where('subjects.0.slug', $slugs[2])->where('subjects.1.slug', $slugs[0]));
    $this->get(profileOf($this->member)->publicUrl())->assertSee(SubjectArea::query()->where('slug', $slugs[2])->value('name'));

    ($this->save)([])->assertSessionHasNoErrors();
    expect(DB::table('profile_subjects')->count())->toBe(0);
});

it('takes only subjects from the list', function () {
    ($this->save)(['made-up'])->assertSessionHasErrors('subjects');
    ($this->save)([SubjectArea::query()->where('level', 1)->value('slug')])->assertSessionHasErrors('subjects');

    // A subject that OpenAlex dropped stays with members who have it.
    $subject = SubjectArea::query()->where('level', 4)->first();
    ($this->save)([$subject->slug])->assertSessionHasNoErrors();
    $subject->update(['is_active' => false]);
    ($this->save)([$subject->slug])->assertSessionHasNoErrors();
    expect(app(SubjectDirectory::class)->search($subject->name))->toBeEmpty();
    $this->actingAs(member())->put('/app/profile/subjects', ['subjects' => [$subject->slug]])->assertSessionHasErrors('subjects');
});

it('exports and deletes the member\'s subjects', function () {
    $subject = SubjectArea::query()->where('level', 2)->first();
    ($this->save)([$subject->slug]);
    $data = app(ProfilesPersonalData::class);
    expect($data->export($this->member->id)['subjects'])->toBe([$subject->name]);
    $data->anonymise($this->member->id);
    expect(DB::table('profile_subjects')->count())->toBe(0);
});
