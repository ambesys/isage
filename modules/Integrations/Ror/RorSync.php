<?php

namespace Modules\Integrations\Ror;

use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Integrations\Contracts\FollowsRor;
use Modules\Integrations\Enums\RorImportStatus;
use Modules\Integrations\Models\RorImport;
use Modules\Integrations\Support\JsonArrayReader;
use Throwable;
use ZipArchive;

/**
 * Keeps a local copy of ROR (docs/INTEGRATION_SPECIFICATION.md §3). Until the
 * final swap the live copy is not touched, so any failure leaves it in use.
 */
class RorSync
{
    private const BATCH = 500;

    /** @param iterable<FollowsRor> $followers */
    public function __construct(
        private readonly ZenodoReleases $releases,
        private readonly RorTables $tables,
        private readonly RorReport $report,
        #[Tag('ror-followers')] private readonly iterable $followers = [],
    ) {}

    /** Returns the finished run, or null when another run is still busy. */
    public function run(bool $force = false): ?RorImport
    {
        $lock = Cache::lock('ror-sync', 3 * 3600);
        if (! $lock->get()) {
            return null;
        }

        try {
            // We hold the lock, so a run that still says "running" was killed.
            RorImport::query()->where('status', RorImportStatus::Running)
                ->update(['status' => RorImportStatus::Failed, 'error' => 'The run stopped before it finished.', 'finished_at' => now()]);

            $import = RorImport::query()->create(['status' => RorImportStatus::Running, 'started_at' => now()]);
            $this->attempt($import, $force);
            if (! $import->status->isProblem() && RorImport::current()) {
                $this->follow($import);
            }
        } finally {
            $lock->release();
        }

        rescue(fn () => $this->report->send($import));

        return $import;
    }

    private function attempt(RorImport $import, bool $force): void
    {
        $file = 'ror/'.$import->id.'.zip';
        $disk = Storage::disk('local');

        try {
            $release = $this->releases->latest();
            $import->fill(['version' => $release->version, 'checksum' => $release->checksum]);

            if (! $force && $this->alreadyHandled($release->version)) {
                $import->status = RorImportStatus::NoChange;

                return;
            }

            $disk->makeDirectory('ror');
            $this->releases->download($release, $disk->path($file));

            $this->tables->emptyStaging();
            $import->schema_version = $this->load($disk->path($file));
            $import->counts = $this->tables->compare();
            $this->assertPlausible($import->counts['total']);

            $this->tables->publishStaging();
            $import->status = RorImportStatus::Imported;
        } catch (Throwable $e) {
            $import->status = $e instanceof RorException ? $e->status : RorImportStatus::Failed;
            $import->error = $e instanceof RorException ? $e->getMessage() : 'Unexpected error: '.class_basename($e).'. Details are in the application log.';
            if (! $e instanceof RorException) {
                report($e);
            }
        } finally {
            $disk->delete($file);
            rescue(fn () => $this->tables->emptyStaging());
            $import->finished_at = now();
            $import->save();
        }
    }

    /** Lets other modules catch up with the live copy. A failure here does not undo the import. */
    private function follow(RorImport $import): void
    {
        $counts = $import->counts ?? [];
        try {
            foreach ($this->followers as $follower) {
                $counts += $follower->follow();
            }
        } catch (Throwable $e) {
            report($e);
            $import->error = 'The ROR copy is fine, but updating the linked organizations stopped with an error. Details are in the application log. The next run tries again.';
        }
        $import->update(['counts' => $counts === [] ? null : $counts, 'error' => $import->error]);
    }

    /** A release that staff rolled back is not imported again by the schedule. */
    private function alreadyHandled(string $version): bool
    {
        return RorImport::query()->where('version', $version)
            ->whereIn('status', [RorImportStatus::Imported, RorImportStatus::RolledBack])->exists();
    }

    /** Reads the zip into the staging table and returns the schema version. */
    private function load(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RorException('The downloaded file is not a zip archive.');
        }

        try {
            $names = array_values(array_filter(
                array_map(fn (int $i) => (string) $zip->getNameIndex($i), range(0, max(0, $zip->numFiles - 1))),
                fn (string $name) => str_ends_with($name, '-ror-data.json'),
            ));
            $stream = count($names) === 1 ? $zip->getStream($names[0]) : false;
            if ($stream === false) {
                throw new RorException('The zip archive does not hold exactly one ROR data file.');
            }

            return $this->loadStream($stream);
        } finally {
            $zip->close();
        }
    }

    /** @param resource $stream */
    private function loadStream($stream): string
    {
        $supported = (int) config('integrations.ror.schema_major');
        $newest = '0';
        $rows = [];

        try {
            foreach (JsonArrayReader::read($stream) as $record) {
                $schema = (string) data_get($record, 'admin.last_modified.schema_version');
                if (! preg_match('/^\d+(\.\d+)*$/', $schema)) {
                    throw new RorException('A record has no schema version.');
                }
                if ((int) $schema !== $supported) {
                    throw new RorException("The release uses schema version {$schema}. This site supports version {$supported}.x, so nothing was imported.", RorImportStatus::BlockedSchema);
                }
                $newest = version_compare($schema, $newest, '>') ? $schema : $newest;

                $rows[] = RorRecordMapper::row($record);
                if (count($rows) === self::BATCH) {
                    $this->tables->addToStaging($rows);
                    $rows = [];
                }
            }
        } catch (RorException $e) {
            throw $e;
        } catch (\JsonException|\RuntimeException $e) {
            // Database errors are RuntimeExceptions too, but they are not about the file.
            throw $e instanceof \PDOException ? $e : new RorException('The data file is broken: '.$e->getMessage());
        }

        if ($rows !== []) {
            $this->tables->addToStaging($rows);
        }

        return $newest;
    }

    private function assertPlausible(int $total): void
    {
        $live = DB::table(RorTables::LIVE)->count();
        $drop = (int) config('integrations.ror.max_drop_percent');

        if ($total === 0) {
            throw new RorException('The release has no records.');
        }
        if ($total < $live * (100 - $drop) / 100) {
            throw new RorException("The release has {$total} records and the current copy has {$live}. A fall of more than {$drop}% is not plausible, so nothing was imported.");
        }
    }

    /** Puts the previous copy back. Returns the run that was undone, or null when there is nothing to go back to. */
    public function rollback(): ?RorImport
    {
        $lock = Cache::lock('ror-sync', 600);
        if (! $lock->get()) {
            return null;
        }

        try {
            $current = RorImport::current();
            if (! $current || ! DB::table(RorTables::PREVIOUS)->exists()) {
                return null;
            }

            $this->tables->restorePrevious();
            $current->update(['status' => RorImportStatus::RolledBack]);
            // The undone copy must not become "previous", or a second rollback would bring it back.
            DB::table(RorTables::PREVIOUS)->truncate();

            return $current;
        } finally {
            $lock->release();
        }
    }
}
