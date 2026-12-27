<?php

namespace Modules\Platform\Services;

use Illuminate\Support\Facades\Log;
use Modules\Platform\Enums\ScanResult;

/**
 * Sends a file to a ClamAV service (clamd) and reads its answer. The file is
 * streamed from memory: it is never written to disk unencrypted.
 * Off until CLAMAV_ADDRESS is set.
 */
class VirusScanner
{
    private const CHUNK = 1024 * 1024;

    public function enabled(): bool
    {
        return filled(config('services.clamav.address'));
    }

    public function scan(string $bytes): ScanResult
    {
        if (! $this->enabled()) {
            return ScanResult::Off;
        }

        $answer = $this->ask($bytes);

        $result = match (true) {
            $answer === 'stream: OK' => ScanResult::Clean,
            str_ends_with($answer, ' FOUND') => ScanResult::Infected,
            default => ScanResult::Unavailable,
        };
        if ($result !== ScanResult::Clean) {
            Log::warning('Virus scan: '.$result->value, ['answer' => mb_substr($answer, 0, 200)]);
        }

        return $result;
    }

    private function ask(string $bytes): string
    {
        $timeout = (int) config('services.clamav.timeout');
        $socket = @stream_socket_client((string) config('services.clamav.address'), $code, $message, min(5, $timeout));
        if ($socket === false) {
            return 'no connection: '.$message;
        }

        try {
            stream_set_timeout($socket, $timeout);
            $this->write($socket, "zINSTREAM\0");
            foreach (str_split($bytes, self::CHUNK) as $chunk) {
                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }
            $this->write($socket, pack('N', 0));

            return trim((string) stream_get_line($socket, 4096, "\0"));
        } catch (\RuntimeException $e) {
            // It stops reading when a file is over its size limit, and says so.
            return trim((string) @stream_get_line($socket, 4096, "\0")) ?: $e->getMessage();
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function write($socket, string $data): void
    {
        for ($sent = 0; $sent < strlen($data); $sent += $n) {
            $n = @fwrite($socket, substr($data, $sent));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('connection lost');
            }
        }
    }
}
