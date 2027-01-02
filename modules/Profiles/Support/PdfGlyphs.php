<?php

namespace Modules\Profiles\Support;

use Smalot\PdfParser\Element\ElementArray;
use Smalot\PdfParser\Font;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\PDFObject;

/**
 * Where each piece of text on a PDF page ends. Programs cut lines into pieces
 * anywhere, often in the middle of a word, so only the gap between two pieces
 * tells whether there is a space. Distances are in the text's own units.
 */
final class PdfGlyphs
{
    /** The smallest gap that counts as a space, as a part of the font size. A real space is about 0.25. */
    public const SPACE = 0.13;

    /** @var array<string, array{bytes: int, widths: array<int, float>, default: float|null}|null> */
    private array $fonts = [];

    public function __construct(private readonly Page $page) {}

    /**
     * For each text command, in the order of Page::getDataTm(): its text, how far its
     * last letter reaches, and where the next piece starts when it is not moved.
     * Null is what the file does not tell.
     *
     * @param  array<mixed>  $commands  from Page::extractRawData()
     * @return list<array{text: string|null, ink: float|null, pen: float|null}>
     */
    public function pieces(array $commands): array
    {
        $state = ['font' => '', 'size' => 1.0, 'Tc' => 0.0, 'Tw' => 0.0, 'Tz' => 100.0];
        $stack = $out = [];
        foreach ($commands as $command) {
            $operator = (string) $command[PDFObject::OPERATOR];
            $value = $command[PDFObject::COMMAND];
            if ($operator === 'q') {
                $stack[] = $state;
            } elseif ($operator === 'Q') {
                $state = array_pop($stack) ?? $state;
            } elseif ($operator === 'Tf' && is_string($value)) {
                $parts = explode(' ', trim($value)) + [1 => '1'];
                $state['font'] = ltrim($parts[0], '/');
                $state['size'] = (float) $parts[1];
            } elseif (in_array($operator, ['Tc', 'Tw', 'Tz'], true) && is_string($value)) {
                $state[$operator] = (float) $value;
            } elseif (in_array($operator, ['Tj', 'TJ', "'", '"'], true)) {
                $out[] = $this->piece(is_array($value) ? $value : [$command], $state);
            }
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $parts
     * @param  array{font: string, size: float, Tc: float, Tw: float, Tz: float}  $state
     * @return array{text: string|null, ink: float|null, pen: float|null}
     */
    private function piece(array $parts, array $state): array
    {
        $letters = $this->page->getFont($state['font']);
        $font = $this->font($state['font']);
        $text = '';
        $pen = $ink = 0.0;
        $known = $font !== null;
        foreach ($parts as $part) {
            $value = (string) $part[PDFObject::COMMAND];
            if ($part[PDFObject::TYPE] === 'n') {
                $pen -= (float) $value / 1000 * $state['size'];

                continue;
            }
            $shown = (string) $letters?->decodeText([$part]);
            $gap = $pen - $ink > self::SPACE * abs($state['size']);
            $text .= ($gap && $text !== '' && $shown !== '' && ! str_ends_with($text, ' ') && ! str_starts_with($shown, ' ') ? ' ' : '').$shown;
            $bytes = $part[PDFObject::TYPE] === '<' ? $this->hex($value) : $this->unescape($value);
            foreach ($bytes === '' ? [] : str_split($bytes, $font['bytes'] ?? 1) as $glyph) {
                $width = $font === null ? null : ($font['widths'][(int) hexdec(bin2hex($glyph))] ?? $font['default']);
                $known = $known && $width !== null;
                $ink = $pen += ($width ?? 0) / 1000 * $state['size'] + $state['Tc'] + ($glyph === ' ' ? $state['Tw'] : 0);
            }
        }

        return ['text' => $letters === null ? null : $text,
            'ink' => $known ? $ink * $state['Tz'] / 100 : null, 'pen' => $known ? $pen * $state['Tz'] / 100 : null];
    }

    /** @return array{bytes: int, widths: array<int, float>, default: float|null}|null */
    private function font(string $id): ?array
    {
        if (! array_key_exists($id, $this->fonts)) {
            $font = $this->page->getFont($id);
            $this->fonts[$id] = $font === null ? null : ($font->has('DescendantFonts') ? $this->wide($font) : $this->simple($font));
        }

        return $this->fonts[$id];
    }

    /** @return array{bytes: int, widths: array<int, float>, default: float|null}|null */
    private function simple(Font $font): ?array
    {
        $widths = $this->numbers($font->get('Widths'));
        $first = (int) (string) $font->get('FirstChar');

        return $widths === [] ? null : ['bytes' => 1, 'default' => null,
            'widths' => array_combine(range($first, $first + count($widths) - 1), array_map(fn ($w) => is_array($w) ? 0.0 : $w, $widths))];
    }

    /**
     * Fonts with two bytes per letter. "W" lists widths as "first [w w w]" or "first last w".
     *
     * @return array{bytes: int, widths: array<int, float>, default: float|null}|null
     */
    private function wide(Font $font): ?array
    {
        $inner = $font->get('DescendantFonts');
        $inner = $inner instanceof ElementArray ? ($inner->getContent()[0] ?? null) : $inner;
        if (! str_starts_with((string) $font->get('Encoding'), 'Identity') || ! $inner instanceof PDFObject) {
            return null;
        }
        $list = $this->numbers($inner->get('W'));
        $widths = [];
        for ($i = 0; $i + 1 < count($list);) {
            $first = is_array($list[$i]) ? 0 : (int) $list[$i];
            if (is_array($list[$i + 1])) {
                foreach ($list[$i + 1] as $n => $width) {
                    $widths[$first + $n] = $width;
                }
                $i += 2;
            } else {
                $width = $list[$i + 2] ?? 0.0;
                for ($code = $first; $code <= min((int) $list[$i + 1], 65535) && ! is_array($width); $code++) {
                    $widths[$code] = $width;
                }
                $i += 3;
            }
        }
        $default = (string) $inner->get('DW');

        return ['bytes' => 2, 'widths' => $widths, 'default' => is_numeric($default) ? (float) $default : 1000.0];
    }

    /** @return list<float|list<float>> */
    private function numbers(mixed $list): array
    {
        if (! $list instanceof ElementArray) {
            return [];
        }
        $out = [];
        foreach ($list->getContent() as $item) {
            $out[] = $item instanceof ElementArray
                ? array_values(array_map(fn ($n) => (float) (string) $n->getContent(), $item->getContent()))
                : (float) (string) $item->getContent();
        }

        return $out;
    }

    private function hex(string $value): string
    {
        $value = (string) preg_replace('/[^0-9a-f]/i', '', $value);

        return (string) hex2bin(strlen($value) % 2 ? $value.'0' : $value);
    }

    private function unescape(string $value): string
    {
        return (string) preg_replace_callback('/\\\\([0-7]{1,3}|\r\n|.)/s', fn (array $m) => match (true) {
            ctype_digit($m[1]) => chr((int) octdec($m[1]) & 255),
            default => ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", "\n" => '', "\r" => '', "\r\n" => ''][$m[1]] ?? $m[1],
        }, $value);
    }
}
