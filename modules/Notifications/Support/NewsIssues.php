<?php

namespace Modules\Notifications\Support;

/** The issues of "News from iSage". Each has a mail and a public page: resources/views/news/{issue}-mail and {issue}-page. */
final class NewsIssues
{
    /** @var array<string, array{title: string, campaign: string, notice: string}> */
    public const ALL = [
        '2027-01' => ['title' => 'Happy New Year', 'campaign' => 'new-year-2027', 'notice' => 'Thank you for being one of our first members. See how to add your membership to LinkedIn, share it and invite a colleague.'],
    ];

    /** The public page of an issue. The campaign names say which issue and button, never who. */
    public static function url(string $issue, string $button = 'page'): string
    {
        return route('news.show', ['issue' => $issue, 'utm_source' => 'news', 'utm_medium' => 'email', 'utm_campaign' => self::ALL[$issue]['campaign'], 'utm_content' => $button])
            .($button === 'page' ? '' : '#'.$button);
    }
}
