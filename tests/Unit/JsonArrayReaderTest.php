<?php

use Modules\Integrations\Support\JsonArrayReader;

function readJson(string $json): array
{
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $json);
    rewind($stream);

    return iterator_to_array(JsonArrayReader::read($stream), false);
}

it('reads objects with brackets, quotes and backslashes inside strings', function () {
    $records = [['a' => 'x } ] " \\ {', 'b' => ['c' => ['é', '\\"']]], ['a' => '\\'], []];

    expect(readJson(json_encode($records, JSON_PRETTY_PRINT)))->toHaveCount(3)
        ->and(readJson(json_encode([$records[0], $records[1]])))->toBe([$records[0], $records[1]]);
});

it('reads records that cross the edges of the read buffer', function () {
    $records = [];
    for ($i = 0; $i < 400; $i++) {
        $records[] = ['i' => $i, 'text' => str_repeat('\\"', 700 + $i)];
    }

    expect(readJson(json_encode($records)) === $records)->toBeTrue();
});

it('refuses incomplete or wrong files', fn (string $json) => expect(fn () => readJson($json))->toThrow(RuntimeException::class))
    ->with(['', '[', '[{"a":1}', '[{"a":"x', '{"a":1}', '[{"a":1}]{"b":2}']);
