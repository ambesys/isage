<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Platform\Services\SignatureImage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

/** Blue ink on greyish paper, as in a photo. */
function scannedSignature(int $paper = 205, bool $ink = true): UploadedFile
{
    $image = imagecreatetruecolor(600, 400);
    imagefill($image, 0, 0, ($paper << 16) | ($paper << 8) | $paper);
    if ($ink) {
        imagefilledrectangle($image, 100, 150, 499, 169, 0x1A2B80);
        imagefilledrectangle($image, 300, 100, 309, 249, 0x1A2B80);
    }
    imagejpeg($image, $path = tempnam(sys_get_temp_dir(), 'sig').'.jpg', 95);

    return new UploadedFile($path, 'signature.jpg', 'image/jpeg', null, true);
}

function certificateHash($user): string
{
    return app(CertificateRenderer::class)->designHash(membershipOf($user), CertificateTemplate::query()->where('holder_type', 'individual')->sole(),
        ['public_id' => '3GR0H7KTM54MZVPX', 'name' => 'Ada Lovelace', 'category' => 'Researcher', 'issued_at' => now()->startOfDay()]);
}

it('stores a signature privately, with the paper removed and cropped to the ink', function () {
    $this->actingAs(staff('super_admin'))->post('/admin/settings/signature', ['file' => scannedSignature()])->assertSessionHasNoErrors();

    expect(settings('membership.signature_style'))->toBe('image')->and(Storage::disk('public')->allFiles())->toBe([]);
    $image = imagecreatefromstring(Storage::disk('local')->get('signature/certificate.png'));
    $alpha = fn (int $x, int $y) => (imagecolorat($image, $x, $y) >> 24) & 0x7F;
    expect(imagesx($image))->toBeBetween(398, 404)->and(imagesy($image))->toBeBetween(148, 154)
        ->and($alpha(5, 5))->toBe(127)          // paper
        ->and($alpha(205, 60))->toBeLessThan(10); // ink
});

it('is for staff who may change settings, and has no public address', function () {
    $this->actingAs(member())->post('/admin/settings/signature', ['file' => scannedSignature()])->assertNotFound();
    $this->actingAs(staff('support_admin'))->post('/admin/settings/signature', ['file' => scannedSignature()])->assertForbidden();
    app(SignatureImage::class)->save(scannedSignature());

    $this->get('/storage/signature/certificate.png')->assertNotFound();
    $this->actingAs(staff('super_admin'))->get('/admin/settings')->assertInertia(fn ($p) => $p->where('signature', fn ($v) => str_starts_with($v, 'data:image/png')));
    $this->get('/')->assertDontSee('signature/certificate');
});

it('refuses pictures without a signature and files that are not pictures', function (Closure $file) {
    $this->actingAs(staff('super_admin'))->post('/admin/settings/signature', ['file' => $file()])->assertSessionHasErrors('file');
    expect(app(SignatureImage::class)->exists())->toBeFalse()->and(settings('membership.signature_style'))->toBe('typed');
})->with([
    'empty paper' => [fn () => scannedSignature(ink: false)],
    'dark picture' => [fn () => scannedSignature(paper: 20)],
    'svg' => [fn () => UploadedFile::fake()->createWithContent('s.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
]);

it('prints the choice from the settings, and falls back to the typed name', function () {
    $user = issuedMember();
    settings()->set(['membership.signer_name' => 'Grace Example', 'membership.signature_style' => 'typed']);
    $typed = certificateHash($user);
    settings()->set(['membership.signature_style' => 'image']);
    expect(certificateHash($user))->toBe($typed); // nothing uploaded yet

    app(SignatureImage::class)->save(scannedSignature());
    expect(certificateHash($user))->not->toBe($typed);

    $this->actingAs(staff('super_admin'))->delete('/admin/settings/signature')->assertSessionHasNoErrors();
    expect(certificateHash($user))->toBe($typed)->and(settings('membership.signature_style'))->toBe('typed')
        ->and(app(SignatureImage::class)->exists())->toBeFalse();
});

it('accepts only the listed choices', function () {
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => ['membership.signature_style' => 'fax']])->assertSessionHasErrors();
    expect(settings('membership.signature_style'))->toBe('typed');
});
