<?php

use Modules\Integrations\Support\CheckDigits;

it('accepts real identifiers and refuses typing mistakes', function (string $method, string $id, bool $valid) {
    expect(CheckDigits::valid($method, $id))->toBe($valid);
})->with([
    ['orcid', '0000-0002-1825-0097', true],
    ['orcid', '0000-0002-1694-233X', true],
    ['orcid', '0000-0002-1825-0098', false],
    ['orcid', '0000-0002-1852-0097', false], // two digits swapped
    ['orcid', '0000-0002-1825', false],
    ['isni', '0000000121032683', true],
    ['isni', '0000000121032684', false],
    ['issn', '2049-3630', true],
    ['issn', '2434-561X', true],
    ['issn', '2049-3603', false],
    ['ror', '042nb2s44', true],
    ['ror', '05dxps055', true],
    ['ror', '042nb2s45', false],
    ['ror', '042nb2z44', false],
    ['lei', 'HWUPKR0MPOU8FGXBT394', true],
    ['lei', 'HWUPKR0MPOU8FGXBT349', false],
]);
