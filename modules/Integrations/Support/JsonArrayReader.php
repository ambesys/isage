<?php

namespace Modules\Integrations\Support;

use Generator;
use JsonException;
use RuntimeException;

/**
 * Reads the objects of one large JSON array from a stream, one at a time.
 * The ROR file is about 350 MB unpacked, far more than a worker may use.
 */
final class JsonArrayReader
{
    private const CHUNK = 1 << 18;

    /**
     * @param  resource  $stream
     * @return Generator<int, array<string, mixed>>
     *
     * @throws RuntimeException|JsonException
     */
    public static function read($stream): Generator
    {
        $buffer = '';
        $position = 0;
        $start = null;      // where the current object begins in the buffer
        $depth = 0;
        $inString = false;
        $closed = false;

        while (! feof($stream)) {
            $chunk = fread($stream, self::CHUNK);
            if ($chunk === false) {
                throw new RuntimeException('The file could not be read to the end.');
            }
            $buffer .= $chunk;
            $length = strlen($buffer);

            while ($position < $length) {
                $position += strcspn($buffer, $inString ? '"\\' : '"{}[]', $position);
                if ($position >= $length) {
                    break;
                }
                $char = $buffer[$position];

                if ($inString) {
                    if ($char === '\\') {
                        if ($position + 1 >= $length) {
                            break; // the escaped character is in the next chunk
                        }
                        $position += 2;

                        continue;
                    }
                    $inString = false;
                } elseif ($char === '"') {
                    $inString = true;
                } elseif ($char === '{' || $char === '[') {
                    if ($depth === 0 && ($char !== '[' || $closed)) {
                        throw new RuntimeException('The file is not one JSON array.');
                    }
                    if ($depth === 1) {
                        $start = $position;
                    }
                    $depth++;
                } else {
                    $depth--;
                    if ($depth === 1 && $start !== null) {
                        $record = json_decode(substr($buffer, $start, $position - $start + 1), true, 64, JSON_THROW_ON_ERROR);
                        $start = null;
                        yield $record;
                    } elseif ($depth === 0) {
                        $closed = true;
                    } elseif ($depth < 0) {
                        throw new RuntimeException('The JSON is broken.');
                    }
                }
                $position++;
            }

            // Keep only what is still needed.
            $keepFrom = $start ?? min($position, $length);
            $buffer = substr($buffer, $keepFrom);
            $position -= $keepFrom;
            $start = $start === null ? null : 0;
        }

        if (! $closed || $depth !== 0 || $inString) {
            throw new RuntimeException('The JSON is incomplete.');
        }
    }
}
