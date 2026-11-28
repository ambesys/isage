<?php

/*
| The brand is DB-driven and the platform is independent of any publisher.
| These checks keep hardcoded brand strings and third-party publisher names
| out of application code. config/platform.php is the single allowed home for
| placeholder defaults.
*/

function scanForLiterals(array $patterns): array
{
    $roots = ['app', 'modules', 'routes', 'config', 'resources/views', 'resources/js', 'database'];
    $allowed = [realpath(base_path('config/platform.php'))];
    $hits = [];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! preg_match('/\.(php|js|vue|ts|css)$/', $file->getFilename())) {
                continue;
            }
            if (in_array($file->getRealPath(), $allowed, true)) {
                continue;
            }

            $contents = file_get_contents($file->getRealPath());
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $contents)) {
                    $hits[] = str_replace(base_path().'/', '', $file->getRealPath()).' matches '.$pattern;
                }
            }
        }
    }

    return $hits;
}

it('contains no hardcoded placeholder brand strings outside config/platform.php', function () {
    expect(scanForLiterals(['/Academic Network \(Placeholder\)/', '/\bACNET\b/']))->toBe([]);
});

it('contains no references to any specific publisher in application code', function () {
    expect(scanForLiterals(['/\bIORO\b/i']))->toBe([]);
});
