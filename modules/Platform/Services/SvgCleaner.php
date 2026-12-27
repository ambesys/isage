<?php

namespace Modules\Platform\Services;

use DOMDocument;
use DOMElement;
use Illuminate\Validation\ValidationException;

/**
 * Rebuilds an uploaded SVG from a short list of drawing elements and
 * attributes. Scripts, event handlers, links and outside files never reach the
 * stored file. Things that would change how the logo looks are refused with
 * an explanation instead of being dropped silently.
 */
class SvgCleaner
{
    public const MAX_KB = 512;

    private const NS = 'http://www.w3.org/2000/svg';

    private const MAX_ELEMENTS = 3000;

    private const ELEMENTS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'linearGradient', 'radialGradient', 'stop', 'clipPath'];

    /** Dropped without a message: they draw nothing. */
    private const SILENT = ['title', 'desc', 'metadata'];

    private const ATTRIBUTES = [
        'id', 'd', 'points', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'width', 'height', 'viewBox', 'preserveAspectRatio',
        'transform', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'clip-path', 'clipPathUnits', 'opacity', 'color', 'display', 'visibility',
        'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-opacity', 'stroke-dasharray', 'stroke-dashoffset',
        'gradientUnits', 'gradientTransform', 'spreadMethod', 'offset', 'stop-color', 'stop-opacity',
    ];

    private int $count = 0;

    public function clean(string $svg): string
    {
        if (strlen($svg) > self::MAX_KB * 1024) {
            $this->refuse('The SVG is too large. The limit is '.self::MAX_KB.' KB.');
        }
        if (stripos($svg, '<!ENTITY') !== false) {
            $this->refuse('The SVG contains entity definitions, which are not allowed.');
        }

        $source = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $svg !== '' && $source->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $source->documentElement : null;
        if ($root === null || $root->localName !== 'svg' || $root->namespaceURI !== self::NS) {
            $this->refuse('The file is not a valid SVG.');
        }

        $this->count = 0;
        $target = new DOMDocument('1.0', 'UTF-8');
        $target->appendChild($this->copy($root, $target));
        /** @var DOMElement $clean */
        $clean = $target->documentElement;

        if (! $clean->hasAttribute('viewBox')) {
            [$width, $height] = [(float) $clean->getAttribute('width'), (float) $clean->getAttribute('height')];
            if ($width <= 0 || $height <= 0) {
                $this->refuse('The SVG has no size. Export it again with a view box.');
            }
            $clean->setAttribute('viewBox', "0 0 {$width} {$height}");
        }

        return (string) $target->saveXML($clean);
    }

    private function copy(DOMElement $element, DOMDocument $target): DOMElement
    {
        if (++$this->count > self::MAX_ELEMENTS) {
            $this->refuse('The SVG has too many shapes for a logo. Simplify it and try again.');
        }

        $copy = $target->createElementNS(self::NS, $element->localName);
        foreach ($this->attributes($element) as $name => $value) {
            if (in_array($name, self::ATTRIBUTES, true) && $this->isSafe($value)) {
                $copy->setAttribute($name, $value);
            }
        }

        foreach ($element->childNodes as $child) {
            // Editors add their own namespaces (Inkscape, Illustrator); they draw nothing.
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::NS || in_array($child->localName, self::SILENT, true)) {
                continue;
            }
            if (! in_array($child->localName, self::ELEMENTS, true)) {
                $this->refuse(match ($child->localName) {
                    'image' => 'The SVG only wraps a picture. Export the logo as real vector shapes.',
                    'text' => 'The SVG contains live text. Convert the text to outlines and export it again.',
                    'style' => 'The SVG uses a style sheet. Export it with "presentation attributes" instead.',
                    default => "The SVG contains <{$child->localName}>, which is not allowed. Export it as plain shapes.",
                });
            }
            $copy->appendChild($this->copy($child, $target));
        }

        return $copy;
    }

    /** @return array<string, string> attributes, with style="…" written out; styles win, as in a browser */
    private function attributes(DOMElement $element): array
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            if ($attribute->namespaceURI === null) {
                $attributes[$attribute->localName] = trim($attribute->value);
            }
        }
        foreach (explode(';', $attributes['style'] ?? '') as $rule) {
            [$name, $value] = array_pad(explode(':', $rule, 2), 2, '');
            if (trim($value) !== '') {
                $attributes[strtolower(trim($name))] = trim($value);
            }
        }

        return $attributes;
    }

    /** The only reference allowed is to a gradient or clip path in the same file. */
    private function isSafe(string $value): bool
    {
        return ! preg_match('/url|[<>\\\\]|&|script/i', $value) || preg_match('/^url\(\s*["\']?#[\w.-]+["\']?\s*\)$/', $value) === 1;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
