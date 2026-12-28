<?php

namespace Modules\Admin\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Disk space, age of the off-server backups and failed background jobs.
 * Shown to staff on the dashboard; problems are also sent by CheckServer.
 */
class ServerHealth
{
    /** @return array<int, array{key: string, label: string, value: string, ok: bool, advice: ?string}> */
    public function checks(): array
    {
        return [...$this->disks(), ...$this->backups(), $this->failedJobs()];
    }

    /** @return array<int, array{key: string, label: string, value: string, ok: bool, advice: ?string}> */
    private function disks(): array
    {
        $limit = (int) config('platform.server.disk_alert_percent');
        $volumeFrom = (array) config('platform.server.volume_from_percent');
        $checks = $reached = [];
        foreach ((array) config('platform.server.disks') as $label => $path) {
            [$total, $free] = $this->space($path);
            if ($total <= 0) {
                $checks[] = $this->check("disk:{$label}", $label, 'Not readable', false, 'The free space could not be read.');

                continue;
            }
            $used = (int) round(100 * (1 - $free / $total));
            if ($used >= ($volumeFrom[$label] ?? 101)) {
                $reached[] = "{$label} {$used}%";
            }
            $checks[] = $this->check(
                "disk:{$label}", $label,
                "{$used}% used, ".number_format($free / 1e9, 1).' GB free',
                $used < $limit,
                "The alert starts at {$limit}%. Free up space or use a larger disk before it is full, or the site stops saving data.",
            );
        }
        if ($volumeFrom === []) {
            return $checks;
        }
        $limits = implode(', ', array_map(fn (string $label, int $percent) => "{$label} {$percent}%", array_keys($volumeFrom), $volumeFrom));
        $checks[] = $this->check(
            'disk:volume', 'Extra disk', $reached === [] ? 'Not needed yet' : 'Needed: '.implode(', ', $reached), $reached === [],
            "Time to attach the planned 50 GB volume and move the site to it. The limits are: {$limits}.",
        );

        return $checks;
    }

    /**
     * The website's process may only look inside its own folder (open_basedir),
     * so it cannot measure the server's disk. The scheduled server:check can,
     * and its last reading is used here. It counts for an hour: after that the
     * scheduler has stopped, and "Not readable" is right.
     *
     * @return array{float, float} total and free bytes
     */
    protected function space(string $path): array
    {
        $key = 'server.disk.'.md5($path);
        [$total, $free] = $this->measure($path);
        if ($total > 0) {
            Cache::put($key, [$total, $free], now()->addHour());

            return [$total, $free];
        }

        return Cache::get($key, [0.0, 0.0]);
    }

    /** @return array{float, float} */
    protected function measure(string $path): array
    {
        return [(float) @disk_total_space($path), (float) @disk_free_space($path)];
    }

    /** @return array<int, array{key: string, label: string, value: string, ok: bool, advice: ?string}> */
    private function backups(): array
    {
        if (! config('platform.server.backups_expected')) {
            return [$this->check('backups', 'Off-server backups', 'Not set up', true)];
        }

        $checks = [];
        foreach (['database' => 'Database backup', 'files' => 'File backup'] as $kind => $label) {
            $hours = (int) config("platform.server.backup_max_hours.{$kind}");
            $at = $this->backedUpAt($kind);
            $checks[] = $this->check(
                "backup:{$kind}", $label, $at ? $at->diffForHumans() : 'Never',
                $at !== null && $at->greaterThan(now()->subHours($hours)),
                "The newest copy outside the server should be less than {$hours} hours old. Look at the server's log: journalctl -t isage-backup",
            );
        }

        return $checks;
    }

    /** Written by the server's backup script after a successful upload. */
    private function backedUpAt(string $kind): ?CarbonImmutable
    {
        $time = @file_get_contents(config('platform.server.backup_status_path')."/{$kind}");

        try {
            return $time ? CarbonImmutable::parse(trim($time)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{key: string, label: string, value: string, ok: bool, advice: ?string} */
    private function failedJobs(): array
    {
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return $this->check('failed_jobs', 'Failed background jobs, last 24 hours', (string) $failed, $failed === 0,
            'Something such as an e-mail or a certificate was not finished. List them with: php artisan queue:failed');
    }

    /** @return array{key: string, label: string, value: string, ok: bool, advice: ?string} */
    private function check(string $key, string $label, string $value, bool $ok, ?string $advice = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'ok' => $ok, 'advice' => $ok ? null : $advice];
    }
}
