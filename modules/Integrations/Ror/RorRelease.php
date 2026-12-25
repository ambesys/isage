<?php

namespace Modules\Integrations\Ror;

final readonly class RorRelease
{
    public function __construct(
        public string $version,
        public string $url,
        public string $checksum,    // "md5:…" as published by Zenodo
        public int $size,
    ) {}
}
