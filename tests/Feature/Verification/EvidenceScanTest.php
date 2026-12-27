<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Models\VerificationEvidence;

function scannerSays(ScanResult ...$results): void
{
    $scanner = Mockery::mock(VirusScanner::class);
    $scanner->shouldReceive('enabled')->andReturn($results !== [ScanResult::Off]);
    $scanner->shouldReceive('scan')->andReturn(...$results);
    app()->instance(VirusScanner::class, $scanner);
}

function sendEvidence($test, $user = null, int $files = 1)
{
    $user ??= member();
    $degree = tap((new AcademicQualification)->forceFill(['user_id' => $user->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD in Chemistry', 'institution_name_text' => 'University of Testing', 'end_year' => 2019]))->save();

    return $test->actingAs($user)->post('/app/verification', [
        'claim_type' => 'degree', 'target' => $degree->ulid, 'statement' => 'Scan of my diploma.',
        'files' => array_map(fn ($i) => fakePdf("page {$i}", "file{$i}.pdf"), range(1, $files)),
    ]);
}

beforeEach(fn () => Notification::fake());

it('refuses an infected file and keeps nothing', function () {
    scannerSays(ScanResult::Infected);

    sendEvidence($this)->assertSessionHasErrors('files');

    expect(VerificationClaim::query()->count())->toBe(0)
        ->and(Storage::disk('private_documents')->allFiles('evidence'))->toBe([]);
});

it('lets staff open a file only after its scan', function (ScanResult $result, bool $opens, string $shown) {
    scannerSays($result);
    sendEvidence($this)->assertSessionHasNoErrors();
    $evidence = VerificationEvidence::query()->sole();
    $officer = staff('verification_officer');

    $response = $this->actingAs($officer)->get("/admin/verification/evidence/{$evidence->ulid}");
    $opens ? $response->assertRedirect() : $response->assertNotFound();

    $this->actingAs($officer)->get("/admin/verification/{$evidence->claim->request->ulid}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('claims.0.evidence.0.scan', $shown)->where('claims.0.evidence.0.viewable', $opens));
})->with([
    'clean' => [ScanResult::Clean, true, 'clean'],
    'scanner does not answer' => [ScanResult::Unavailable, false, 'waiting'],
    'no scanner set up' => [ScanResult::Off, true, 'none'],
]);

it('scans waiting and older files later, and deletes infected ones', function () {
    $user = member();
    scannerSays(ScanResult::Unavailable, ScanResult::Off);
    sendEvidence($this, $user, 2)->assertSessionHasNoErrors();
    expect(VerificationEvidence::query()->orderBy('id')->pluck('scan_status')->all())->toBe(['waiting', null]);

    scannerSays(ScanResult::Clean, ScanResult::Infected);
    $this->artisan('verification:scan-evidence')->expectsOutputToContain('Clean: 1. Infected and deleted: 1.')->assertSuccessful();

    [$clean, $infected] = VerificationEvidence::query()->orderBy('id')->get()->all();
    expect($clean->scan_status)->toBe('clean')->and($clean->canBeOpened())->toBeTrue()
        ->and($infected->scan_status)->toBe('infected')->and($infected->file_path)->toBeNull()->and($infected->canBeOpened())->toBeFalse()
        ->and(Storage::disk('private_documents')->allFiles('evidence'))->toHaveCount(1)
        ->and(VerificationEvent::query()->where('event', 'evidence_infected')->count())->toBe(1);
    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'A document was deleted');

    // Nothing is left to scan.
    $this->artisan('verification:scan-evidence')->expectsOutputToContain('Clean: 0. Infected and deleted: 0.')->assertSuccessful();
});

it('keeps files waiting while the scanner is down, and skips a damaged file', function () {
    scannerSays(ScanResult::Unavailable);
    sendEvidence($this, null, 2)->assertSessionHasNoErrors();
    $this->artisan('verification:scan-evidence')->expectsOutputToContain('does not answer')->assertSuccessful();
    expect(VerificationEvidence::query()->where('scan_status', 'waiting')->count())->toBe(2);

    Storage::disk('private_documents')->put(VerificationEvidence::query()->orderBy('id')->firstOrFail()->file_path, 'damaged');
    scannerSays(ScanResult::Clean);
    $this->artisan('verification:scan-evidence')->expectsOutputToContain('Clean: 1. Infected and deleted: 0. Could not be read: 1.')->assertSuccessful();
    expect(VerificationEvidence::query()->orderBy('id')->pluck('scan_status')->all())->toBe(['waiting', 'clean']);
});

it('does nothing without a scanner', function () {
    scannerSays(ScanResult::Off);
    $this->artisan('verification:scan-evidence')->expectsOutputToContain('No virus scanner')->assertSuccessful();
});
