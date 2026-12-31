<?php

namespace Modules\Integrations\Ror;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Integrations\Enums\RorImportStatus;
use Modules\Integrations\Models\RorImport;
use Modules\Notifications\Notifications\PlatformNotice;

/** Tells the staff who manage integrations how a run went. Sent for every run. */
class RorReport
{
    public function send(RorImport $import): void
    {
        $staff = User::permission('integrations.manage')->get()->merge(User::role('super_admin')->get())->unique('id');

        Notification::send($staff, new PlatformNotice('data_import', $this->title($import), $this->lines($import)));
    }

    private function title(RorImport $import): string
    {
        return match ($import->status) {
            RorImportStatus::Imported => "ROR sync: updated to {$import->version}",
            RorImportStatus::NoChange => 'ROR sync: no new release',
            RorImportStatus::BlockedSchema => 'ROR sync stopped: new data format',
            default => 'ROR sync failed',
        };
    }

    /** @return array<int, string> */
    private function lines(RorImport $import): array
    {
        $count = fn (string $key) => number_format($import->counts[$key] ?? 0);

        if ($import->status === RorImportStatus::NoChange) {
            return ["The newest ROR release is {$import->version}, which was already handled.", ...$this->organizationLines($import)];
        }

        if ($import->status->isProblem()) {
            $current = RorImport::current();

            return [
                (string) $import->error,
                $current ? "The last good copy ({$current->version}) is still in use." : 'There is no ROR copy yet, so organization search has no ROR results.',
                'After solving the cause, run the import again with: php artisan ror:sync',
            ];
        }

        $lines = [
            "Release {$import->version} was imported, with schema version {$import->schema_version}.",
            "Records: {$count('total')}, of which {$count('active')} are active.",
            "Added: {$count('added')}. Changed: {$count('changed')}. Newly retired: {$count('retired')}.",
        ];
        if (($import->counts['removed'] ?? 0) > 0) {
            $lines[] = "No longer in the release: {$count('removed')}.";
        }

        return [...$lines, ...$this->organizationLines($import)];
    }

    /** @return array<int, string> */
    private function organizationLines(RorImport $import): array
    {
        $counts = $import->counts ?? [];
        $lines = [];
        if (isset($counts['organizations_updated'])) {
            $lines[] = "Linked organizations: {$counts['organizations_updated']} updated, {$counts['prompts_sent']} asked to accept a change, {$counts['references_moved']} moved to a successor, {$counts['for_review']} for staff to review (Admin → Organizations).";
        }
        if ($import->error) {
            $lines[] = $import->error;
        }

        return $lines;
    }
}
