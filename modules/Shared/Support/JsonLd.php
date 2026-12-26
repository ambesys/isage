<?php

namespace Modules\Shared\Support;

/** Schema.org data for search engines. Facts from the page only: no ratings, no invented numbers. */
final class JsonLd
{
    /** @param array<int, array<string, mixed>> $nodes */
    public static function encode(array $nodes): string
    {
        // The HEX flags keep "</script>" in a title from ending the script element.
        return json_encode(['@context' => 'https://schema.org', '@graph' => self::filled($nodes)],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, string>  $trail  name => address, from the home page down to this page
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $trail): array
    {
        $items = [];
        foreach ($trail as $name => $url) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => (string) $name, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * Without empty values, at any depth.
     *
     * @param  array<int|string, mixed>  $values
     * @return array<int|string, mixed>
     */
    private static function filled(array $values): array
    {
        $values = array_map(fn ($v) => is_array($v) ? self::filled($v) : $v, $values);

        return array_filter($values, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
