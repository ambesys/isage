<?php

use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;

/** Starts a tiny stand-in for clamd that speaks its INSTREAM protocol, for one connection. */
function fakeClamd(): string
{
    return <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0');
    fwrite(STDOUT, stream_socket_get_name($server, false)."\n");
    $c = stream_socket_accept($server, 20);
    if ($argv[1] === 'silent') { sleep(3); exit; }
    $read = function (int $n) use ($c) { $s = ''; while (strlen($s) < $n) { $p = fread($c, $n - strlen($s)); if ($p === '' || $p === false) exit; $s .= $p; } return $s; };
    if ($read(10) !== "zINSTREAM\0") exit;
    $data = '';
    while ($n = unpack('N', $read(4))[1]) $data .= $read($n);
    fwrite($c, match (true) {
        $argv[1] === 'limit' => "INSTREAM size limit exceeded. ERROR\0",
        str_contains($data, 'TEST-VIRUS') => "stream: Test.Virus FOUND\0",
        default => 'stream: '.(strlen($data) === (int) $argv[2] ? 'OK' : 'wrong length')."\0",
    });
    PHP;
}

function scanWith(string $mode, string $bytes): ScanResult
{
    $process = proc_open([PHP_BINARY, '-r', fakeClamd(), '--', $mode, (string) strlen($bytes)], [1 => ['pipe', 'w']], $pipes);
    config(['services.clamav.address' => 'tcp://'.trim((string) fgets($pipes[1])), 'services.clamav.timeout' => 1]);

    try {
        return app(VirusScanner::class)->scan($bytes);
    } finally {
        proc_terminate($process);
        proc_close($process);
    }
}

it('sends the whole file and understands the answer', function (string $mode, string $bytes, ScanResult $expected) {
    expect(scanWith($mode, $bytes))->toBe($expected);
})->with([
    'clean, several chunks' => ['normal', str_repeat('0123456789abcdef', 160000), ScanResult::Clean],
    'infected' => ['normal', 'x TEST-VIRUS x', ScanResult::Infected],
    'over its limit' => ['limit', 'x', ScanResult::Unavailable],
    'no answer in time' => ['silent', 'x', ScanResult::Unavailable],
]);

it('is off without an address, and unavailable when nothing listens', function () {
    config(['services.clamav.address' => null]);
    expect(app(VirusScanner::class)->scan('x'))->toBe(ScanResult::Off);

    config(['services.clamav.address' => 'tcp://127.0.0.1:1', 'services.clamav.timeout' => 1]);
    expect(app(VirusScanner::class)->scan('x'))->toBe(ScanResult::Unavailable);
});
