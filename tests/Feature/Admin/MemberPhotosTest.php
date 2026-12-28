<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Storage::fake('public');
});

it('shows the photo in both lists and on the member page, and links to the membership', function () {
    $user = issuedMember(['name' => 'Mia Member']);
    $this->actingAs($user)->post('/app/profile/photo', ['photo' => fakePng('me.png', 300, 300)])->assertSessionHasNoErrors();
    $url = profileOf($user)->photo->url();
    $id = membershipOf($user)->displayId();

    $this->actingAs(staff('super_admin'))->get('/admin/members?q=Mia')->assertInertia(fn ($p) => $p->where('members.data.0.photo', $url));
    $this->get('/admin/memberships?q=Mia')->assertInertia(fn ($p) => $p->where('memberships.data.0.photo', $url));
    $this->get("/admin/members/{$user->ulid}")->assertInertia(fn ($p) => $p->where('member.photo', $url)->where('member.membership.public_id', $id));
});

it('works without a photo and does not ask the database for each row', function () {
    $staff = staff('super_admin');
    $count = function (string $path) use ($staff): int {
        $this->actingAs($staff)->get($path)->assertOk(); // fills the caches
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($path)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    issuedMember(['name' => 'First Person']);
    $before = [$count('/admin/members'), $count('/admin/memberships')];
    foreach (range(1, 4) as $n) {
        issuedMember(['name' => "Person {$n}"]);
    }

    expect([$count('/admin/members'), $count('/admin/memberships')])->toBe($before);
    $this->get('/admin/members?q=First')->assertInertia(fn ($p) => $p->where('members.data.0.photo', null));
});
