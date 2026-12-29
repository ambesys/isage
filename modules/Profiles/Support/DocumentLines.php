<?php

namespace Modules\Profiles\Support;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * The text of a PDF or Word file as lines, in reading order. "size" is the font
 * size (0 when unknown). Works in memory: nothing is written to disk.
 *
 * @phpstan-type Line array{text: string, size: float}
 */
final class DocumentLines
{
    private const PAGES = 15;

    private const LINES = 1500;

    private const XML_BYTES = 8 * 1024 * 1024;

    /** @return list<Line> empty when the file has no readable text */
    public static function pdf(string $bytes): array
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDataTmFontInfoHasToBeIncluded(true);
        $config->setDecodeMemoryLimit(20 * 1024 * 1024);

        $lines = [];
        foreach (array_slice((new Parser([], $config))->parseContent($bytes)->getPages(), 0, self::PAGES) as $page) {
            $y = null;
            foreach ($page->getDataTm() as $piece) {
                $matrix = $piece[0];
                $text = (string) $piece[1];
                $size = round(abs((float) ($piece[3] ?? 0)) * (abs((float) $matrix[3]) ?: 1.0), 1);
                $last = array_key_last($lines);
                if ($last !== null && $y !== null && abs($y - (float) $matrix[5]) < 2) {
                    $lines[$last]['text'] .= ' '.$text;
                    $lines[$last]['size'] = max($lines[$last]['size'], $size);
                } else {
                    $lines[] = ['text' => $text, 'size' => $size];
                }
                $y = (float) $matrix[5];
            }
        }

        return self::clean($lines);
    }

    /** @return list<Line> */
    public static function word(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return [];
        }
        // The size is checked first, so that a small file cannot unpack into a huge one.
        $stat = $zip->statName('word/document.xml');
        $xml = $stat !== false && $stat['size'] <= self::XML_BYTES ? $zip->getFromName('word/document.xml', self::XML_BYTES) : false;
        $zip->close();
        if ($xml === false || $xml === '') {
            return [];
        }

        $reader = \XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (! $reader instanceof \XMLReader) {
            return [];
        }
        $lines = [''];
        $more = $reader->read();
        while ($more) {
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->name === 'mc:Fallback') {
                $more = $reader->next(); // a second copy of a text box

                continue;
            }
            $at = array_key_last($lines);
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                match ($reader->name) {
                    'w:t' => $lines[$at] .= $reader->readString(),
                    'w:tab' => $lines[$at] .= "\t",
                    'w:br', 'w:cr', 'w:p' => $lines[] = '',
                    'w:numPr' => $lines[$at] = '• '.$lines[$at],
                    default => null,
                };
            }
            $more = $reader->read();
        }

        return self::clean(array_map(fn (string $text) => ['text' => $text, 'size' => 0.0], $lines));
    }

    /**
     * @param  list<Line>  $lines
     * @return list<Line>
     */
    private static function clean(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $text = mb_scrub($line['text']);
            $text = strtr($text, ["\u{00A0}" => ' ', "\u{00AD}" => '', "\u{200B}" => '', 'ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl']);
            $text = (string) preg_replace(['/[^\P{C}\t]+/u', '/ *\t[\t ]*/u', '/ {2,}/u'], ['', "\t", ' '], $text);
            $text = trim($text);
            if ($text !== '' && preg_match('/^(page )?\d+( (of|\/) \d+)?$/i', $text) !== 1 && count($out) < self::LINES) {
                $out[] = ['text' => mb_substr($text, 0, 1000), 'size' => $line['size']];
            }
        }

        return $out;
    }
}
