<?php

namespace Modules\Notifications\Support;

use Illuminate\Support\HtmlString;

/**
 * Text for the Markdown e-mail templates. Titles and lines can contain names and
 * messages that members typed, so every sign that Markdown understands is written
 * as an HTML entity. A name can then never become a link, a heading or a button.
 */
class MailText
{
    public static function plain(mixed $text): HtmlString
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return new HtmlString((string) preg_replace_callback(
            '/[!-\/:-@\[-`{-~]/',
            fn (array $sign) => '&#'.ord($sign[0]).';',
            $text,
        ));
    }
}
