<?php

use Illuminate\Support\Facades\DB;

it('saves every later change to who sees a section, for that member and section only', function () {
    $owner = member();
    $other = member();
    $saved = fn ($user, string $section) => DB::table('profile_section_visibility')->where('profile_id', profileOf($user)->id)->where('section', $section)->value('visibility');

    foreach ([$owner, $other] as $user) {
        $this->actingAs($user)->put('/app/profile/visibility', ['sections' => ['about' => 'public', 'roles' => 'public']])->assertRedirect();
    }

    foreach (['members', 'private', 'public', 'connections'] as $level) {
        $this->actingAs($owner)->put('/app/profile/visibility', ['sections' => ['about' => $level]])->assertRedirect();
        expect($saved($owner, 'about'))->toBe($level)
            ->and($saved($owner, 'roles'))->toBe('public')
            ->and($saved($other, 'about'))->toBe('public');
    }
});
