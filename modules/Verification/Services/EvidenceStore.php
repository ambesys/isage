<?php

namespace Modules\Verification\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvidence;

/**
 * Private, encrypted evidence storage (docs/SECURITY_PLAN.md "Uploads"/"File storage").
 * - PDF, JPEG or PNG only, at most 10 MB, type sniffed from the content.
 * - Images are re-encoded with GD (strips EXIF and appended payloads).
 * - PDFs with active content (JavaScript, launch actions, embedded files, forms) are refused (PdfCheck).
 * - Every file is scanned for viruses when a scanner is set up (VirusScanner).
 * - Bytes are encrypted with the application key before they reach the disk;
 *   original file names are stored encrypted too.
 */
class EvidenceStore
{
    public const DISK = 'private_documents';

    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Stored, but staff cannot open it until the virus scanner has answered. */
    public const WAITING = 'waiting';

    private const MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private readonly PdfCheck $pdf, private readonly VirusScanner $scanner) {}

    public function store(VerificationClaim $claim, UploadedFile $file, int $uploadedBy): VerificationEvidence
    {
        $mime = (string) $file->getMimeType();
        if (! isset(self::MIMES[$mime]) || $file->getSize() > self::MAX_BYTES || ! $file->isValid()) {
            throw ValidationException::withMessages(['files' => 'Upload PDF, JPEG or PNG files of at most 10 MB.']);
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $bytes = $mime === 'application/pdf' ? $this->checkPdf($bytes) : $this->reencodeImage($bytes, $mime);

        $scan = $this->scan($bytes);

        $ulid = (string) Str::ulid();
        $path = "evidence/{$claim->ulid}/{$ulid}.bin";
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($bytes));

        return VerificationEvidence::query()->create([
            'ulid' => $ulid,
            'claim_id' => $claim->id,
            'evidence_type' => 'document',
            'file_path' => $path,
            'original_name_enc' => Str::limit($file->getClientOriginalName(), 180, ''),
            'mime' => $mime,
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'scan_status' => $scan,
            'scanned_at' => $scan === ScanResult::Clean->value ? now() : null,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function read(VerificationEvidence $evidence): string
    {
        abort_if($evidence->file_path === null || $evidence->purged_at !== null, 404);

        return Crypt::decryptString((string) Storage::disk(self::DISK)->get($evidence->file_path));
    }

    /** Deletes the file; the record, hash and decision history remain. */
    public function purge(VerificationEvidence $evidence): void
    {
        if ($evidence->file_path) {
            Storage::disk(self::DISK)->delete($evidence->file_path);
        }

        $evidence->forceFill(['file_path' => null, 'original_name_enc' => null, 'purged_at' => now()])->save();
    }

    private function checkPdf(string $bytes): string
    {
        if ($problem = $this->pdf->problem($bytes)) {
            throw ValidationException::withMessages(['files' => $problem]);
        }

        return $bytes;
    }

    /** @return string|null what to store. An infected file is refused; the scanner logs it */
    private function scan(string $bytes): ?string
    {
        $result = $this->scanner->scan($bytes);
        if ($result === ScanResult::Infected) {
            throw ValidationException::withMessages(['files' => 'Our virus scanner found a problem in this file, so it was not saved. Please check your device and try a clean copy.']);
        }

        return match ($result) {
            ScanResult::Clean => ScanResult::Clean->value,
            ScanResult::Unavailable => self::WAITING,
            default => null,
        };
    }

    private function reencodeImage(string $bytes, string $mime): string
    {
        $info = @getimagesizefromstring($bytes);
        $image = $info ? @imagecreatefromstring($bytes) : false;
        if (! $info || ! $image || $info[0] > 8000 || $info[1] > 8000) {
            throw ValidationException::withMessages(['files' => 'This image could not be read.']);
        }

        ob_start();
        $mime === 'image/png' ? imagepng($image, null, 6) : imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }
}
