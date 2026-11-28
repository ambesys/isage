<?php

namespace Modules\Identity\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Identity\Events\DataRequestUpdated;
use Modules\Identity\Models\DataExportRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Services\IdentityPersonalData;
use Modules\Shared\Contracts\PersonalDataContributor;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds the member's data export: one JSON file per module plus their files
 * (certificates, profile photo), zipped on the private disk. The download link
 * is signed and expires (7 days by default).
 */
class BuildDataExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $exportId) {}

    public function handle(IdentityPersonalData $identity): void
    {
        $export = DataExportRequest::query()->findOrFail($this->exportId);
        $user = User::query()->findOrFail($export->user_id);

        /** @var array<int, PersonalDataContributor> $contributors */
        $contributors = [$identity, ...iterator_to_array(app()->tagged('personal-data'))];

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'data-export-'.$export->ulid.'.zip';
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export archive.');
        }

        $zip->addFromString('README.txt', implode("\n", [
            'Your data from '.brand('name'),
            'Exported '.now()->toIso8601String().' (UTC).',
            '',
            'Each JSON file contains the data one part of the platform holds about you.',
            'Verification documents are not included: they are stored encrypted and deleted after a decision.',
            'Internal staff notes are not personal data you provided and are not included.',
        ]));

        foreach ($contributors as $contributor) {
            $zip->addFromString($contributor->key().'.json', (string) json_encode($contributor->export($user->id), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            foreach ($contributor->files($user->id) as $name => [$disk, $path]) {
                if (Storage::disk($disk)->exists($path)) {
                    $zip->addFromString('files/'.$name, (string) Storage::disk($disk)->get($path));
                }
            }
        }

        $zip->close();

        $path = 'exports/'.$export->ulid.'.zip';
        Storage::disk('private_documents')->put($path, (string) file_get_contents($tmp));
        @unlink($tmp);

        $days = (int) settings('privacy.export_link_days');
        $export->forceFill([
            'status' => 'ready', 'file_path' => $path, 'size' => Storage::disk('private_documents')->size($path),
            'completed_at' => now(), 'expires_at' => now()->addDays($days),
        ])->save();

        DataRequestUpdated::dispatch('export_ready', $user, [
            'days' => $days,
            'url' => URL::temporarySignedRoute('app.settings.data.download', $export->expires_at, ['export' => $export->ulid]),
        ]);
    }

    public function failed(?Throwable $e): void
    {
        DataExportRequest::query()->whereKey($this->exportId)->update(['status' => 'failed']);
    }
}
