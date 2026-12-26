<?php

namespace Modules\Platform\Http\Support;

use Illuminate\Http\Request;

/** The filters of a directory, read from the address. Anything malformed counts as absent. */
final class DirectoryInput
{
    private const LAST_PAGE = 1000;

    /**
     * @param  array<int, string>  $keys
     * @return array<string, string> only the filters that were used
     */
    public static function chosen(Request $request, array $keys): array
    {
        $chosen = [];
        foreach ($keys as $key) {
            $value = $request->query($key);
            $value = is_string($value) ? trim(mb_substr($value, 0, 200)) : '';
            if ($value !== '') {
                $chosen[$key] = $key === 'country' ? strtoupper($value) : $value;
            }
        }

        return $chosen;
    }

    public static function page(Request $request): int
    {
        return max(1, min(self::LAST_PAGE, $request->integer('page', 1)));
    }

    /**
     * For example "Researchers: Computer Science, India – Page 3".
     *
     * @param  array<int, string|null>  $context
     */
    public static function title(string $title, array $context, int $page): string
    {
        $context = array_filter($context);

        return $title.($context !== [] ? ': '.implode(', ', $context) : '').($page > 1 ? " – Page {$page}" : '');
    }
}
