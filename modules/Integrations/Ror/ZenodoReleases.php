<?php

namespace Modules\Integrations\Ror;

use Modules\Integrations\Support\ProviderHttp;

/** Finds and downloads releases of the ROR dataset, which ROR publishes on Zenodo. */
class ZenodoReleases
{
    public function latest(): RorRelease
    {
        $record = ProviderHttp::make()->acceptJson()->timeout(30)->retry(3, 2000)
            ->get((string) config('integrations.ror.latest_url'))->throw()->json();

        $version = (string) data_get($record, 'metadata.version');
        $files = collect((array) data_get($record, 'files'))->filter(fn ($f) => str_ends_with((string) data_get($f, 'key'), '-ror-data.zip'))->values();

        if (! preg_match('/^v?\d+(\.\d+){0,3}$/', $version) || $files->count() !== 1) {
            throw new RorException('Zenodo did not list exactly one ROR data file with a version.');
        }

        $release = new RorRelease($version, (string) data_get($files[0], 'links.self'), (string) data_get($files[0], 'checksum'), (int) data_get($files[0], 'size'));

        if (parse_url($release->url, PHP_URL_SCHEME) !== 'https' || parse_url($release->url, PHP_URL_HOST) !== 'zenodo.org') {
            throw new RorException('The download address is not on zenodo.org.');
        }
        if (! preg_match('/^(md5|sha256|sha512):[0-9a-f]{32,128}$/', $release->checksum)) {
            throw new RorException('Zenodo did not publish a checksum we can test.');
        }
        if ($release->size < 1 || $release->size > (int) config('integrations.ror.max_download_bytes')) {
            throw new RorException('The size of the ROR file is not plausible.');
        }

        return $release;
    }

    /** Downloads the release to $path and tests its checksum. */
    public function download(RorRelease $release, string $path): void
    {
        ProviderHttp::make()->timeout(900)->sink($path)->get($release->url)->throw();

        [$algorithm, $expected] = explode(':', $release->checksum, 2);
        if (! is_file($path) || ! hash_equals($expected, (string) hash_file($algorithm, $path))) {
            throw new RorException('The checksum of the downloaded file is wrong.');
        }
    }
}
