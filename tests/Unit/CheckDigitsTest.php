<?php

use Modules\Integrations\Support\CheckDigits;

it('checks ORCID iDs', function (string $id, bool $valid) {
    expect(CheckDigits::valid('orcid', $id))->toBe($valid);
})->with([
    ['0000-0002-1825-0097', true],
    ['0000-0002-1694-233X', true],
    ['0000-0002-1825-0098', false],
    ['0000-0002-1852-0097', false], // two digits swapped
    ['0000-0002-1825', false],
]);
