<?php

namespace Modules\Verification\Services;

/**
 * Refuses PDFs that can do something when opened: scripts, programs,
 * attachments, forms that send data. Also looks inside compressed object
 * streams, where such actions can be hidden, and refuses what it cannot read.
 */
class PdfCheck
{
    private const ACTIVE = '#/(?:JavaScript|Launch|EmbeddedFiles?|RichMedia|SubmitForm|ImportData|GoToR|GoToE)\b'
        .'|/OpenAction\b(?!\s*\[)'                          // [page /Fit] only sets the first view
        .'|/(?:AA|XFA)\s*(?:<<|\[|\d+\s+\d+\s+R)'           // short names need a value, or picture data matches by chance
        .'|/JS\s*(?:\(|<|\d+\s+\d+\s+R)#';

    private const ENCRYPTED = '#/Encrypt\s*(?:<<|\d+\s+\d+\s+R)#';

    /** Filters other than plain compression are not used for object streams by normal software. */
    private const OTHER_FILTER = '#/(?:ASCIIHexDecode|AHx|ASCII85Decode|A85|LZWDecode|LZW|RunLengthDecode|RL|Crypt)\b|/Predictor\s+(?!1\b)\d|/Filter\s+\d+\s+\d+\s+R#';

    private const MAX_STREAMS = 20000;

    private const MAX_DICTIONARY = 65536;

    private const MAX_UNPACKED = 50 * 1024 * 1024;

    /** @return string|null what is wrong, in words for the member */
    public function problem(string $bytes): ?string
    {
        if (! str_starts_with($bytes, '%PDF-')) {
            return 'This file is not a valid PDF.';
        }

        $plain = $this->readable($bytes);
        if (preg_match(self::ENCRYPTED, $plain)) {
            return 'Password-protected PDFs cannot be checked. Please remove the protection, or print the document to a new PDF, and try again.';
        }

        $hidden = $this->objectStreams($bytes);
        if ($hidden === null) {
            return 'This PDF could not be checked. Please print the document to a new PDF and try again.';
        }

        return preg_match(self::ACTIVE, $plain) || preg_match(self::ACTIVE, $this->readable($hidden))
            ? 'PDFs with scripts, forms, attachments or automatic actions cannot be accepted. Please print the document to a new PDF and try again.'
            : null;
    }

    /** Names may be written with codes, such as /J#61vaScript. */
    private function readable(string $bytes): string
    {
        return (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn (array $m) => chr((int) hexdec($m[1])), $bytes);
    }

    /** The unpacked object streams, or null when one cannot be read. */
    private function objectStreams(string $bytes): ?string
    {
        $found = preg_match_all('/(?<!end)stream(?:\r\n|\n|\r)/', $bytes, $matches, PREG_OFFSET_CAPTURE);
        if ($found === false || $found > self::MAX_STREAMS) {
            return null;
        }

        $unpacked = '';
        foreach ($matches[0] as [$keyword, $at]) {
            $before = substr($bytes, max(0, $at - self::MAX_DICTIONARY), min($at, self::MAX_DICTIONARY));
            $object = strrpos($before, 'obj');
            if ($object === false) {
                return null;
            }

            $dictionary = $this->readable(substr($before, $object));
            if (! str_contains($dictionary, '/ObjStm') && ! (preg_match('#/First\b#', $dictionary) && preg_match('#/N\b#', $dictionary))) {
                continue;
            }

            $start = $at + strlen($keyword);
            $end = strpos($bytes, 'endstream', $start);
            $data = substr($bytes, $start, ($end === false ? strlen($bytes) : $end) - $start);
            if (preg_match(self::OTHER_FILTER, $dictionary)) {
                return null;
            }
            if (preg_match('#/(?:FlateDecode|Fl)\b#', $dictionary)) {
                $data = $this->inflate($data, self::MAX_UNPACKED - strlen($unpacked));
                if ($data === null) {
                    return null;
                }
            }
            $unpacked .= $data."\n";
        }

        return $unpacked;
    }

    private function inflate(string $data, int $limit): ?string
    {
        $context = inflate_init(ZLIB_ENCODING_DEFLATE);
        $out = '';
        foreach (str_split($data, 16384) as $chunk) {
            $part = $context ? @inflate_add($context, $chunk) : false;
            if ($part === false || strlen($out) + strlen($part) > $limit) {
                return null;
            }
            $out .= $part;
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return $out;
            }
        }

        return null;
    }
}
