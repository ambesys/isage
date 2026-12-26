<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Follows;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Events\OrganizationsMerged;

beforeEach(function () {
    $person = fn (string $name): User => member([], ['display_name' => $name, 'visibility' => 'public']);
    [$this->ada, $this->ben, $this->cem] = array_map($person, ['Adabel', 'Benedikt', 'Cemile']);
    Notification::fake();
    $this->url = fn (User $user) => profileOf($user)->publicUrl();
    $this->follow = fn (User $by, User $whom) => $this->actingAs($by)->from(($this->url)($whom))->post('/app/network/follow/member/'.profileOf($whom)->username);
});

it('follows and unfollows a member from the profile', function () {
    $this->actingAs($this->ada)->get(($this->url)($this->ben))->assertOk()->assertSee('Follow Benedikt')->assertDontSee('Unfollow');
    ($this->follow)($this->ada, $this->ben)->assertRedirect(($this->url)($this->ben));
    ($this->follow)($this->ada, $this->ben)->assertRedirect();
    expect(DB::table('follows')->count())->toBe(1);
    $this->get(($this->url)($this->ben))->assertSee('Unfollow Benedikt');

    $this->get('/app/network/following')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Network/Following')
        ->where('members.data.0.name', 'Benedikt')->where('members.total', 1)->where('followers.total', 0));
    $this->actingAs($this->ben)->get('/app/network/following')->assertInertia(fn (AssertableInertia $p) => $p->where('followers.data.0.name', 'Adabel')->where('members.total', 0));

    // Nobody can remove what someone else follows.
    $this->delete('/app/network/follow/member/'.$this->ben->ulid)->assertRedirect();
    expect(DB::table('follows')->count())->toBe(1);
    $this->actingAs($this->ada)->delete('/app/network/follow/member/'.$this->ben->ulid)->assertRedirect();
    expect(DB::table('follows')->count())->toBe(0);
});

it('tells the member once, and only about a profile they may see', function () {
    ($this->follow)($this->ada, $this->ben);
    $this->delete('/app/network/follow/member/'.$this->ben->ulid);
    ($this->follow)($this->ada, $this->ben);
    Notification::assertSentToTimes($this->ben, PlatformNotice::class, 1);
    Notification::assertSentTo($this->ben, PlatformNotice::class, fn (PlatformNotice $n, array $channels) => $n->title() === 'Adabel follows you' && $channels === ['database']);

    profileOf($this->cem)->update(['visibility' => 'private']);
    ($this->follow)($this->cem, $this->ada)->assertRedirect();
    Notification::assertNotSentTo($this->ada, PlatformNotice::class);
    $this->actingAs($this->ada)->get('/app/network/following')->assertDontSee('Cemile')->assertInertia(fn (AssertableInertia $p) => $p->where('followers.total', 1)->where('followers.data.0.name', null));
});

it('refuses yourself, hidden profiles and visitors', function () {
    ($this->follow)($this->ada, $this->ada)->assertNotFound();
    $this->get(($this->url)($this->ada))->assertDontSee('Follow Adabel');
    profileOf($this->ben)->update(['visibility' => 'private']);
    ($this->follow)($this->ada, $this->ben)->assertNotFound();
    auth()->logout();
    $this->get(($this->url)($this->cem))->assertOk()->assertDontSee('Follow Cemile');
    $this->post('/app/network/follow/member/'.profileOf($this->cem)->username)->assertRedirect('/login');
    expect(DB::table('follows')->count())->toBe(0);
});

it('keeps a profile that became private in the list without its name', function () {
    ($this->follow)($this->ada, $this->ben);
    profileOf($this->ben)->update(['visibility' => 'private']);
    $this->get('/app/network/following')->assertDontSee('Benedikt')->assertInertia(fn (AssertableInertia $p) => $p->where('members.data.0.name', null)->where('members.data.0.id', $this->ben->ulid));
});

it('removes follows in both directions after a block', function () {
    ($this->follow)($this->ada, $this->ben);
    ($this->follow)($this->ben, $this->ada);
    ($this->follow)($this->cem, $this->ada);
    $this->actingAs($this->ada)->post('/app/network/block/'.profileOf($this->ben)->username);
    expect(DB::table('follows')->pluck('follower_id')->all())->toBe([$this->cem->id]);
    ($this->follow)($this->ben, $this->ada)->assertNotFound();
});

it('follows organizations, without telling them', function () {
    $rep = member();
    $org = organization(['official_name' => 'Follow University', 'slug' => 'follow-university'], $rep);
    $this->actingAs($this->ada)->get('/organization/follow-university')->assertOk()->assertSee('Follow Follow University');
    $this->post('/app/network/follow/organization/follow-university')->assertRedirect();
    $this->get('/organization/follow-university')->assertSee('Unfollow Follow University');
    $this->get('/app/network/following')->assertInertia(fn (AssertableInertia $p) => $p->where('organizations.data.0.name', 'Follow University'));
    Notification::assertNotSentTo($rep, PlatformNotice::class);

    $org->forceFill(['status' => 'suspended'])->save();
    $this->get('/app/network/following')->assertDontSee('Follow University');
    $this->actingAs($this->ben)->post('/app/network/follow/organization/follow-university')->assertNotFound();
    $this->actingAs($this->ada)->delete('/app/network/follow/organization/'.$org->ulid)->assertRedirect();
    expect(DB::table('follows')->count())->toBe(0);
    auth()->logout();
});

it('moves followers when organizations are merged', function () {
    [$kept, $duplicate] = [organization(), organization()];
    $follows = app(Follows::class);
    $follows->followOrganization($this->ada, $kept);
    foreach ([$this->ada, $this->ben] as $user) {
        $follows->followOrganization($user, $duplicate);
    }
    event($event = new OrganizationsMerged($kept, $duplicate, staff()->id));
    expect($event->moved['follows'])->toBe(1)
        ->and(DB::table('follows')->where('organization_id', $kept->id)->count())->toBe(2)->and(DB::table('follows')->count())->toBe(2);
});

it('exports what the member follows and cleans up with the account', function () {
    ($this->follow)($this->ada, $this->ben);
    ($this->follow)($this->cem, $this->ada);
    $data = app(NetworkingPersonalData::class);
    expect(array_column($data->export($this->ada->id)['following_members'], 'name'))->toBe(['Benedikt'])
        ->and(json_encode($data->export($this->ada->id)))->not->toContain('Cemile');
    $data->anonymise($this->ada->id);
    expect(DB::table('follows')->count())->toBe(0);
});
