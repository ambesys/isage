<?php

use Modules\Shared\Support\MaskedEmail;

it('shows enough of an address to recognise it, and no more', function (string $email, string $shown) {
    expect(MaskedEmail::of($email))->toBe($shown);
})->with([
    ['some.person@example.org', 'so•••n@example.org'],
    ['amina@example.org', 'am•••a@example.org'],
    ['li@example.org', 'l•••@example.org'],
    ['éloïse@example.org', 'él•••e@example.org'],
]);
