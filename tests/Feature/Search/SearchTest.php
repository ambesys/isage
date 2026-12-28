<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Identity\Actions\AccountDeletion;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Organizations\Actions\MergeOrganizations;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileContact;
use Modules\Search\Models\SearchDocument;
use Modules\Search\Services\Search;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    $this->ada = issuedMember(['email' => 'secret.address@example.org'], ['headline' => 'Chemistry of glaciers', 'bio' => 'Biographyword', 'city' => 'Leiden', 'country_code' => 'NL']);
    $this->reader = issuedMember([], ['given_name' => 'Reader', 'family_name' => 'Person', 'display_name' => 'Reader Person', 'country_code' => 'IN']);

    $this->work = function (User $user, string $title, array $attrs = []): OrganizationAffiliation {
        $a = new OrganizationAffiliation($attrs + ['position_title' => $title, 'organization_name_text' => 'Glacier Institute', 'is_current' => true]);
        $a->user_id = $user->id;
        $a->save();

        return $a;
    };
    $this->sections = fn (User $user, array $levels) => $this->actingAs($user)->put('/app/profile/visibility', ['sections' => $levels])->assertRedirect();
    /** Names of what is found. */
    $this->find = function (string $text, ?User $viewer = null, array $with = [], string $type = EntityType::PERSON): array {
        commitForSearch();

        return app(Search::class)->find(new SearchQuery(...['type' => $type, 'text' => $text] + $with), $viewer)->getCollection()
            ->map(fn ($m) => $m->display_name ?? $m->official_name ?? $m->title)->all();
    };
    $this->publish = function (User $user, string $title): void {
        $this->actingAs($user)->post('/app/publications/manual', ['type' => 'thesis', 'title' => $title, 'role' => 'author', 'authors' => ['Ada Lovelace'], 'author' => 0, 'container' => 'Example University', 'year' => 1998])
            ->assertSessionHasNoErrors()->assertRedirect('/app/profile/publications');
    };
});

it('finds a member by name, headline, place, role and workplace', function (string $text) {
    ($this->work)($this->ada, 'Icekeeper');

    expect(($this->find)($text))->toBe(['Ada Lovelace']);
})->with(['Lovelace', 'love', 'ada LOVELACE', 'glaciers chemistry', 'Leiden', 'Icekeeper', 'Glacier Institute']);

it('never searches private details, and does not even store them', function () {
    $contact = new ProfileContact(['type' => 'phone', 'value' => 'phoneword 555']);
    $contact->user_id = $this->ada->id;
    $contact->save();
    ($this->sections)($this->ada, ['contact' => 'public']);
    $id = membershipOf($this->ada)->public_id;

    foreach (['secret.address', 'phoneword', 'Biographyword', $id] as $text) {
        expect(($this->find)($text))->toBe([])->and(($this->find)($text, $this->reader))->toBe([]);
    }
    $stored = SearchDocument::query()->get()->map(fn ($d) => $d->title.$d->body)->implode(' ');
    expect($stored)->toContain('Ada Lovelace')->not->toContain('secret.address')->not->toContain('phoneword')->not->toContain('Biographyword')->not->toContain($id);
});

it('follows who may see the profile', function (string $level, array $guest, array $member) {
    profileOf($this->ada)->update(['visibility' => $level]);

    expect(($this->find)('Lovelace'))->toBe($guest)->and(($this->find)('Lovelace', $this->reader))->toBe($member);
})->with([
    'public' => ['public', ['Ada Lovelace'], ['Ada Lovelace']],
    'members' => ['members', [], ['Ada Lovelace']],
    'connections' => ['connections', [], []],
    'private' => ['private', [], []],
]);

it('follows who may see each section, also when it changes later', function () {
    ($this->work)($this->ada, 'Icekeeper');
    foreach (['members' => [[], ['Ada Lovelace']], 'private' => [[], []], 'connections' => [[], []], 'public' => [['Ada Lovelace'], ['Ada Lovelace']]] as $level => [$guest, $member]) {
        ($this->sections)($this->ada, ['affiliations' => $level]);
        expect(($this->find)('Icekeeper'))->toBe($guest)->and(($this->find)('Icekeeper', $this->reader))->toBe($member);
    }
});

it('does not let a filter reveal a hidden section', function () {
    $org = organization();
    $subject = SubjectArea::query()->where('level', SubjectArea::TOPIC)->firstOrFail();
    ($this->work)($this->ada, 'Fellow', ['organization_id' => $org->id, 'organization_name_text' => null]);
    $this->actingAs($this->ada)->put('/app/profile/subjects', ['subjects' => [$subject->slug]])->assertSessionHasNoErrors()->assertRedirect();
    $filters = [['organization' => (string) $org->id], ['subject' => $subject->slug], ['subject' => $subject->parent->slug], ['role' => 'professor']];

    foreach ($filters as $filter) {
        expect(($this->find)('Lovelace', null, ['facets' => $filter]))->toBe(['Ada Lovelace']);
    }
    ($this->sections)($this->ada, ['affiliations' => 'members', 'subjects' => 'members', 'roles' => 'members']);
    foreach ($filters as $filter) {
        expect(($this->find)('Lovelace', null, ['facets' => $filter]))->toBe([])
            ->and(($this->find)('Lovelace', $this->reader, ['facets' => $filter]))->toBe(['Ada Lovelace']);
    }
});

it('lists only active members who did not opt out', function (Closure $change) {
    expect(($this->find)('Lovelace', $this->reader))->toBe(['Ada Lovelace']);
    $change->call($this);
    expect(($this->find)('Lovelace', $this->reader))->toBe([])
        ->and(SearchDocument::query()->where('entity_type', 'person')->where('entity_id', $this->ada->id)->count())->toBe(0);
})->with([
    'opted out' => [fn () => $this->actingAs($this->ada)->put('/app/settings/privacy', ['indexing_opt_in' => false, 'show_in_directories' => false])->assertRedirect()],
    'suspended account' => [fn () => $this->ada->forceFill(['status' => AccountStatus::Suspended])->save()],
    'suspended membership' => [fn () => membershipOf($this->ada)->forceFill(['status' => MembershipStatus::Suspended])->save()],
    'e-mail not confirmed' => [fn () => $this->ada->forceFill(['email_verified_at' => null])->save()],
    'deleted account' => [fn () => $this->ada->delete()],
]);

it('forgets a member whose account is erased', function () {
    ($this->publish)($this->ada, 'Quiet libraries of the north');
    expect(($this->find)('Quiet libraries', null, [], EntityType::PUBLICATION))->toBe(['Quiet libraries of the north']);

    app(AccountDeletion::class)->request($this->ada->fresh(), null);
    app(AccountDeletion::class)->complete(AccountDeletionRequest::query()->firstOrFail());

    expect(SearchDocument::query()->get()->map(fn ($d) => $d->title.$d->body)->implode(' '))->not->toContain('Lovelace')->not->toContain('Quiet libraries');
});

it('checks again when showing results, so an outdated copy reveals nothing', function () {
    Queue::fake(); // the copy is no longer kept up to date
    profileOf($this->ada)->update(['visibility' => 'private']);

    commitForSearch();
    $page = app(Search::class)->find(new SearchQuery(EntityType::PERSON, 'Lovelace'), null);
    expect(SearchDocument::query()->where('entity_id', $this->ada->id)->where('entity_type', 'person')->exists())->toBeTrue()
        ->and($page->total())->toBe(0)->and($page->items())->toBe([]);
});

it('does not treat an unconfirmed or suspended visitor as a member', function (array $state) {
    profileOf($this->ada)->update(['visibility' => 'members']);
    $this->reader->forceFill($state)->save();

    expect(($this->find)('Lovelace', $this->reader))->toBe([]);
})->with([[['email_verified_at' => null]], [['status' => AccountStatus::Suspended]]]);

it('finds a publication only for people who may see it on a profile', function () {
    ($this->publish)($this->ada, 'Quiet libraries');
    $find = fn (?User $viewer = null) => ($this->find)('Quiet', $viewer, [], EntityType::PUBLICATION);
    expect($find())->toBe(['Quiet libraries']);

    ($this->sections)($this->ada, ['publications' => 'members']);
    expect($find())->toBe([])->and($find($this->reader))->toBe(['Quiet libraries']);

    profileOf($this->ada)->update(['visibility' => 'private']);
    expect($find())->toBe([])->and($find($this->reader))->toBe([]);
});

it('finds public organizations by their other names in ROR, and not those waiting for review', function () {
    rorTestRecord('https://ror.org/0testse01', ['name' => 'Institute of Northern Ice', 'aliases' => ['INIX', 'Institut für Nordeis']]);
    $org = organization(['official_name' => 'Institute of Northern Ice']);
    $org->identifiers()->create(['type' => 'ror', 'value' => 'https://ror.org/0testse01', 'status' => 'verified', 'source' => 'ror']);
    $org->identifiers()->first()->forceFill(['exclusive_key' => 'ror:https://ror.org/0testse01'])->save();
    organization(['official_name' => 'Northern Waiting Room', 'status' => 'pending']);

    expect(($this->find)('inix', null, [], EntityType::ORGANIZATION))->toBe(['Institute of Northern Ice'])
        ->and(($this->find)('Nordeis', null, ['kinds' => ['university'], 'country' => 'NL'], EntityType::ORGANIZATION))->toBe(['Institute of Northern Ice'])
        ->and(($this->find)('Northern', null, ['kinds' => ['journal']], EntityType::ORGANIZATION))->toBe([])
        ->and(($this->find)('Northern', null, [], EntityType::ORGANIZATION))->toBe(['Institute of Northern Ice']);
});

it('finds people under the new name when their institution is renamed or merged', function () {
    $org = organization(['official_name' => 'Oldname College']);
    ($this->work)($this->ada, 'Fellow', ['organization_id' => $org->id, 'organization_name_text' => null]);
    $org->update(['official_name' => 'Newname College']);
    expect(($this->find)('Oldname'))->toBe([])->and(($this->find)('Newname'))->toBe(['Ada Lovelace']);

    $kept = organization(['official_name' => 'Joined University']);
    app(MergeOrganizations::class)->handle($kept, $org->fresh(), staff('organization_admin'));
    expect(($this->find)('Joined'))->toBe(['Ada Lovelace'])->and(($this->find)('Newname'))->toBe([])
        ->and(($this->find)('Newname', null, [], EntityType::ORGANIZATION))->toBe([]);
});

it('puts names first and never sorts by the number of publications', function () {
    profileOf($this->reader)->update(['headline' => 'Reads Lovelace']);
    issuedMember([], ['display_name' => 'Zoe Lovelace-Byron', 'given_name' => 'Zoe', 'family_name' => 'Lovelace-Byron']);
    issuedMember([], ['display_name' => 'Lovelace', 'given_name' => 'Lovelace', 'family_name' => null]);
    ($this->publish)($this->reader, 'One');
    ($this->publish)($this->reader, 'Two');

    expect(($this->find)('Lovelace'))->toBe(['Lovelace', 'Ada Lovelace', 'Zoe Lovelace-Byron', 'Reader Person']);
});

it('copes with short names, other scripts and search signs', function () {
    issuedMember([], ['display_name' => 'Wu Li', 'given_name' => 'Wu', 'family_name' => 'Li']);
    issuedMember([], ['display_name' => '山田太郎', 'given_name' => '太郎', 'family_name' => '山田']);

    issuedMember([], ['display_name' => 'Zoe Byron-Li', 'given_name' => 'Zoe', 'family_name' => 'Byron-Li']);

    expect(($this->find)('Li'))->toBe(['Wu Li', 'Zoe Byron-Li'])
        ->and(($this->find)('太郎'))->toBe(['山田太郎'])
        ->and(($this->find)('+Lovelace* -Ada "('))->toBe(['Ada Lovelace']);
    foreach (['%', '_', '***', '@@@', '"', '!'] as $signs) {
        expect(($this->find)($signs))->toBe([]);
    }
});

it('pages through results without repeating anyone', function () {
    foreach (range(1, 5) as $i) {
        issuedMember([], ['display_name' => "Same Name {$i}"]);
    }
    $pages = array_map(fn (int $page) => ($this->find)('Same Name', null, ['page' => $page, 'perPage' => 2]), [1, 2, 3, 4]);

    expect($pages)->toBe([['Same Name 1', 'Same Name 2'], ['Same Name 3', 'Same Name 4'], ['Same Name 5'], []]);
});

it('rebuilds the copy, removes leftovers and creates nobody', function () {
    [$users, $profiles] = [User::query()->count(), IndividualProfile::query()->count()];
    DB::table('search_documents')->delete();
    DB::table('search_documents')->insert(['entity_type' => 'person', 'entity_id' => 999999, 'audience' => 'public', 'title' => 'Ghost', 'body' => '', 'indexed_at' => now()->subDay()]);

    $this->artisan('search:rebuild')->assertSuccessful();
    expect(($this->find)('Lovelace'))->toBe(['Ada Lovelace'])
        ->and(SearchDocument::query()->where('title', 'Ghost')->exists())->toBeFalse()
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe([$users, $profiles]);
    $this->artisan('search:rebuild nonsense')->assertFailed();
});
