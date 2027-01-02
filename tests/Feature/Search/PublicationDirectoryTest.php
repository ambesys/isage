<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Subjects\SubjectDirectory;
use Modules\Platform\Services\Settings;
use Modules\Publications\Models\Publication;
use Modules\Search\Support\SubjectIcon;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->ada = issuedMember();
    $this->topic = SubjectArea::query()->with('parent.parent')->where('level', SubjectArea::TOPIC)->firstOrFail();
    /** A work on this member's profile, with registry-like details. */
    $this->work = function (User $user, string $title, array $attrs = [], array $subjects = []): Publication {
        $this->actingAs($user)->post('/app/publications/manual', ['type' => 'thesis', 'title' => $title, 'role' => 'author', 'authors' => ['Ada Lovelace', 'Ben Sample'], 'author' => 0, 'container' => 'Example University', 'year' => 1998])
            ->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');
        $work = Publication::query()->where('title', $title)->sole();
        $work->subjects()->sync(collect($subjects)->pluck('id')->all());
        $work->forceFill($attrs + ['language' => 'en'])->save();
        Cache::flush();

        return $work;
    };
    $this->see = function (string $url, array $titles, array $hidden = [], ?User $as = null) {
        if (str_contains($url, 'q=')) {
            commitForSearch();
        }
        $as ? $this->actingAs($as) : auth()->logout();
        $page = $this->get($url)->assertOk();
        array_map(fn ($t) => $page->assertSee($t), $titles);
        array_map(fn ($t) => $page->assertDontSee($t), $hidden);

        return $page;
    };
});

it('lists works newest first and links to their pages', function () {
    $old = ($this->work)($this->ada, 'Old glaciers', ['year' => 1990]);
    ($this->work)($this->ada, 'New rivers', ['year' => 2020, 'is_retracted' => true]);

    ($this->see)('/publications', ['Ada Lovelace, Ben Sample', 'Retracted', '2 publications', $old->publicUrl(), 'noindex'])
        ->assertSeeInOrder(['New rivers', 'Old glaciers']);
});

it('filters by type, subject, year, open licence and DOI, together', function () {
    $field = $this->topic->parent->parent->slug;
    ($this->work)($this->ada, 'Matching work', ['type' => 'journal_article', 'year' => 2020, 'doi' => '10.5555/match', 'license' => 'CC BY 4.0'], [$this->topic]);
    ($this->work)($this->ada, 'Another thing');

    foreach (['type=journal_article', "subject={$this->topic->slug}", "subject={$field}", 'year=2020', 'with=doi', 'with=open_licence', "type=journal_article&subject={$field}&year=2020&with=doi"] as $query) {
        ($this->see)('/publications?'.$query, ['Matching work', '1 publication found'], ['Another thing']);
    }
    foreach (['type=nonsense', 'year=abcd', 'subject=nonsense', 'with=nonsense', 'year[]=2020&type=book'] as $query) {
        ($this->see)('/publications?'.$query, ['Nothing matches this search'], ['Matching work']);
    }
});

it('finds works by title, author, journal and DOI, and can put the newest first', function () {
    ($this->work)($this->ada, 'Glaciers', ['year' => 1990, 'container' => 'Journal of Ice', 'doi' => '10.5555/ice']);
    ($this->work)($this->ada, 'A long study of rivers and glaciers', ['year' => 2020, 'container' => 'River Notes']);

    ($this->see)('/publications?q=Journal+of+Ice', ['1990'], ['A long study']);
    ($this->see)('/publications?q=10.5555/ice', ['1990'], ['A long study']);
    ($this->see)('/publications?q=Sample', ['2 publications found']);
    ($this->see)('/publications?q=glaciers&sort=newest', [])->assertSeeInOrder(['A long study', 'Journal of Ice']);
});

it('never lists a work that its member hides', function () {
    ($this->work)($this->ada, 'Quiet libraries', [], [$this->topic]);
    $reader = issuedMember();
    app(Settings::class)->set(['search.topic_min_items' => 1]);
    $level = fn (string $to) => [$this->actingAs($this->ada)->put('/app/profile/visibility', ['sections' => ['publications' => $to]])->assertRedirect(), Cache::flush()];

    ($this->see)('/publications', ['Quiet libraries']);
    $level('members');
    ($this->see)('/publications', [], ['Quiet libraries']);
    ($this->see)('/publications', ['Quiet libraries'], [], $reader);
    // A topic does not show that members-only works exist, not even to members.
    $this->get("/topics/{$this->topic->slug}")->assertNotFound();
    $level('private');
    ($this->see)('/publications', [], ['Quiet libraries'], $reader);
});

it('gives a topic a page only once enough members and works belong to it', function () {
    $url = "/topics/{$this->topic->slug}";
    app(Settings::class)->set(['search.topic_min_items' => 2]);
    ($this->work)($this->ada, 'First work', [], [$this->topic]);
    auth()->logout();
    $this->get($url)->assertNotFound();
    $this->get('/topics')->assertOk()->assertSee('No topic is large enough yet');
    $this->get('/publications')->assertDontSee('Browse by topic');
    $this->get('/search')->assertOk()->assertDontSee('Browse by subject');

    $this->actingAs($this->ada)->put('/app/profile/subjects', ['subjects' => [$this->topic->slug]])->assertRedirect();
    Cache::flush();
    ($this->see)($url, [$this->topic->name, 'First work', profileOf($this->ada)->display_name, $this->topic->parent->name, 'noindex']);
    ($this->see)("/topics/{$this->topic->parent->parent->slug}", ['First work', 'Narrower topics']);
    ($this->see)('/topics', [$this->topic->name, $this->topic->parent->parent->name]);
    $this->get("/topics/{$this->topic->slug}")->assertSeeInOrder(['aria-label="Breadcrumb"', 'Home</a>', 'Topics</a>', e($this->topic->parent->name).'</a>', 'aria-current="page">'.e($this->topic->name)], false);
    ($this->see)('/search', ['Browse by subject', route('topics.show', $this->topic->parent->parent->slug)]);
    ($this->see)('/publications', ['Browse by topic']);
    $this->get('/topics/nonsense')->assertNotFound();
});

it('names the members who list a work, but nobody who left the directories', function () {
    ($this->work)($this->ada, 'First work');
    $profile = profileOf($this->ada);
    ($this->see)('/publications', ['First work', 'On '.brand('name').':', $profile->publicUrl()]);

    $this->ada->preferences->forceFill(['show_in_directories' => false])->save();
    ($this->see)('/publications', ['First work'], ['On '.brand('name').':', $profile->publicUrl()]);
});

it('leaves out a member who left the directories', function () {
    app(Settings::class)->set(['search.topic_min_items' => 1]);
    ($this->work)($this->ada, 'First work', [], [$this->topic]);
    $this->actingAs($this->ada)->put('/app/profile/subjects', ['subjects' => [$this->topic->slug]])->assertRedirect();
    $profile = profileOf($this->ada);
    $this->ada->preferences->forceFill(['show_in_directories' => false])->save();
    Cache::flush();

    ($this->see)("/topics/{$this->topic->slug}", ['First work', 'No members list this subject yet'], [$profile->publicUrl()]);
});

it('needs no more questions to the database for a longer list', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/publications')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    ($this->work)($this->ada, 'Work one');
    auth()->logout();
    $this->get('/publications'); // fills the cache of the filters
    $few = $count();
    foreach (range(2, 8) as $i) {
        ($this->work)($this->ada, "Work number {$i}");
    }
    auth()->logout();
    $this->get('/publications')->assertSee('Work number 8');
    expect($count())->toBeLessThanOrEqual($few + 1);
});

it('has its own icon for every broad field, and narrower subjects share it', function () {
    app(SubjectDirectory::class)->load();
    $icons = SubjectArea::query()->where('level', SubjectArea::FIELD)->get()->map(fn (SubjectArea $s) => SubjectIcon::for($s));

    expect($icons)->toHaveCount(26)->and($icons->unique())->toHaveCount(26)->not->toContain('books');
    foreach ($icons as $icon) {
        expect(Blade::render('<x-icon :name="$n" />', ['n' => $icon]))->toContain('<path');
    }
    expect(SubjectIcon::for($this->topic->load('parent.parent')))->toBe(SubjectIcon::for($this->topic->parent->parent));
});
