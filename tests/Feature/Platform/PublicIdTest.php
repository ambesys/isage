<?php

use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\PublicIdReservation;
use Modules\Platform\Services\PublicIdAllocator;
use Modules\Platform\Services\PublicIdGenerator;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

it('generates well-formed IDs of every kind', function (PublicIdKind $kind, string $display) {
    $generator = new PublicIdGenerator;
    $ids = array_map(fn () => $generator->generate($kind), range(1, 1000));

    foreach ($ids as $id) {
        expect(PublicId::kindOf($id))->toBe($kind)
            ->and(preg_match_all('/\d/', $id))->toBeGreaterThanOrEqual(2)
            ->and(preg_match_all('/[A-Z]/', $id))->toBeGreaterThanOrEqual(2)
            ->and($id)->not->toMatch('/[01BILOSUZ]/')
            ->and(PublicId::display($id))->toMatch($display)
            ->and(PublicId::normalise(strtolower(PublicId::display($id))))->toBe($id)
            ->and(PublicId::lookalike($id))->toBeNull()
            ->and(PublicIdGenerator::offensive($id))->toBeFalse();
    }
    expect(array_unique($ids))->toHaveCount(1000);
})->with([
    [PublicIdKind::Organization, '/^\w{4}-\w{4}$/'],
    [PublicIdKind::Person, '/^\w{3}-\w{3}-\w{3}$/'],
    [PublicIdKind::Credential, '/^\w{4}-\w{4}-\w{4}-\w{4}$/'],
]);

it('keeps IDs from before format 3 valid', function (string $body, PublicIdKind $kind) {
    expect(PublicId::kindOf($body.PublicId::checkCharacter($body)))->toBe($kind);
})->with([
    ['B01SZ7K3', PublicIdKind::Person],
    ['0B1SZ7K', PublicIdKind::Organization],
    ['0B1SZ7K3M9QX2A4', PublicIdKind::Credential],
]);

it('detects every single-character error, and every neighbour swap except 0 and Z', function () {
    $alphabet = str_split(PublicId::ALPHABET);
    $body = '7K3M9QX2';
    $check = PublicId::checkCharacter($body);

    foreach (range(0, strlen($body) - 1) as $i) {
        foreach ($alphabet as $c) {
            if ($c !== $body[$i]) {
                expect(PublicId::checkCharacter(substr_replace($body, $c, $i, 1)))->not->toBe($check);
            }
        }
    }

    // Known, accepted gap of Luhn mod 32 (docs/PROJECT_OVERVIEW.md, D3).
    $missed = [];
    foreach ($alphabet as $a) {
        foreach ($alphabet as $b) {
            if ($a < $b && PublicId::checkCharacter($a.$b) === PublicId::checkCharacter($b.$a)) {
                $missed[] = $a.$b;
            }
        }
    }
    expect($missed)->toBe(['0Z']);
});

it('reads O as 0 and I or L as 1, and ignores spaces and any kind of dash', function () {
    expect(PublicId::normalise(" oil-7k3m\u{2013}ab "))->toBe('0117K3MAB');
});

it('rejects person IDs that start with 0 and IDs without 2 letters and 2 digits', function (string $body) {
    expect(PublicId::kindOf($body.PublicId::checkCharacter($body)))->toBeNull();
})->with(['0AB12CD3', 'ABCDEFGH', '12345678', 'ABCDEFG', '1234567']);

it('blocks offensive words, including digit lookalikes', function (string $id, bool $blocked) {
    expect(PublicIdGenerator::offensive($id))->toBe($blocked);
})->with([['7KFVCK29', true], ['X5H17T2B', true], ['SEX4K2M7', true], ['7K3M9QX2', false]]);

it('draws again when an ID is taken, and never reuses one', function () {
    $taken = (new PublicIdGenerator)->generate(PublicIdKind::Person);
    $free = (new PublicIdGenerator)->generate(PublicIdKind::Person);
    $generator = Mockery::mock(PublicIdGenerator::class);
    $generator->shouldReceive('generate')->andReturn($taken, $taken, $taken, $free);
    $allocator = new PublicIdAllocator($generator);

    expect(DB::transaction(fn () => $allocator->allocate(PublicIdKind::Person)))->toBe($taken)
        ->and(DB::transaction(fn () => $allocator->allocate(PublicIdKind::Person)))->toBe($free)
        ->and(PublicIdReservation::query()->orderBy('id')->pluck('value')->all())->toBe([$taken, $free]);

    $row = PublicIdReservation::query()->firstOrFail();
    expect($row->delete())->toBeFalse()->and($row->forceFill(['value' => 'X'])->save())->toBeFalse();
});

it('gives up with an error instead of looping forever', function () {
    $taken = (new PublicIdGenerator)->generate(PublicIdKind::Person);
    $generator = Mockery::mock(PublicIdGenerator::class);
    $generator->shouldReceive('generate')->andReturn($taken);
    $allocator = new PublicIdAllocator($generator);
    DB::transaction(fn () => $allocator->allocate(PublicIdKind::Person));

    DB::transaction(fn () => $allocator->allocate(PublicIdKind::Person));
})->throws(RuntimeException::class, 'Could not allocate a free person ID.');
