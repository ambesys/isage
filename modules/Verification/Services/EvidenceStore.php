<?php

namespace Modules\Verification\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvidence;

/**
 * Private, encrypted evidence storage (docs/SECURITY_PLAN.md "Uploads"/"File storage").
 * - PDF, JPEG or PNG only, at most 10 MB, type sniffed from the content.
 * - Images are re-encoded with GD (strips EXIF and appended payloads).
 * - PDFs with active content (JavaScript, launch actions, embedded files, forms) are refused.
 * - Bytes are encrypted with the application key before they reach the disk;
 *   original file names are stored encrypted too.
 */
class EvidenceStore
{
    public const DISK = 'private_documents';

    public const MAX_BYTES = 10 * 1024 * 1024;

    private const MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private const ACTIVE_PDF_CONTENT = '#/(JavaScript|JS|Launch|EmbeddedFile|EmbeddedFiles|OpenAction|AA|RichMedia|XFA|SubmitForm|ImportData|GoToR)\b#';

    public function store(VerificationClaim $claim, UploadedFile $file, int $uploadedBy): VerificationEvidence
    {
        $mime = (string) $file->getMimeType();
        if (! isset(self::MIMES[$mime]) || $file->getSize() > self::MAX_BYTES || ! $file->isValid()) {
            throw ValidationException::withMessages(['files' => 'Upload PDF, JPEG or PNG files of at most 10 MB.']);
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $bytes = $mime === 'application/pdf' ? $this->checkPdf($bytes) : $this->reencodeImage($bytes, $mime);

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
        if (! str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['files' => 'This file is not a valid PDF.']);
        }

        // Decode #xx escapes in PDF names (e.g. /J#61vaScript) before scanning.
        $normalised = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn (array $m) => chr((int) hexdec($m[1])), $bytes);
        if (preg_match(self::ACTIVE_PDF_CONTENT, $normalised)) {
            throw ValidationException::withMessages(['files' => 'PDFs with scripts, forms, attachments or automatic actions cannot be accepted. Please print the document to a new PDF and try again.']);
        }

        return $bytes;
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
