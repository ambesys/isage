<?php

namespace Modules\Notifications\Services;

use Illuminate\Notifications\Messages\MailMessage;
use Modules\Notifications\Models\EmailTemplate;

/**
 * Subject and text around each e-mail. The message itself, its heading and its
 * button come from the code: staff add words around them but cannot remove them.
 */
class EmailTemplates
{
    public const SUBJECT = '{title} · {brand}';

    public const BODY = '{message}';

    /** Placeholder, meaning, and whether it works in the subject. */
    public const PLACEHOLDERS = [
        'message' => ['The message itself (must stay, on a line of its own)', false],
        'title' => ['Heading of the message', true],
        'brand' => ['Name of the site', true],
        'name' => ['Name of the person who gets the e-mail', false],
    ];

    /**
     * @param  array<int, string>  $lines
     * @param  array{subject: string, body: string}|null  $template  only for previews
     */
    public function compose(string $type, string $title, array $lines, ?string $name, ?array $template = null): MailMessage
    {
        $saved = $template === null ? EmailTemplate::query()->where('type', $type)->first() : null;
        $subject = $template['subject'] ?? $saved->subject ?? self::SUBJECT;
        $body = $template['body'] ?? $saved->body ?? self::BODY;
        // strtr replaces once, so a placeholder inside a member's name stays plain text.
        // A heading that already names the site does not need the name again.
        if ($subject === self::SUBJECT && str_contains($title, (string) brand('name'))) {
            $subject = '{title}';
        }
        $values = ['{title}' => $title, '{brand}' => (string) brand('name'), '{name}' => $name ?: 'member'];

        $mail = (new MailMessage)
            ->subject(trim((string) preg_replace('/\s+/u', ' ', strtr($subject, $values))))
            ->greeting($title)
            ->salutation('— '.brand('name'));

        foreach (preg_split('/\R\s*\R/u', trim($body)) ?: [] as $paragraph) {
            foreach (trim($paragraph) === '{message}' ? $lines : [strtr($paragraph, $values)] as $line) {
                $mail->line($line);
            }
        }

        return $mail;
    }

    /** @return array<string, array<int, string>> what staff must change before the text can be saved */
    public function problems(string $subject, string $body): array
    {
        $problems = [];
        foreach (['subject' => $subject, 'body' => $body] as $field => $text) {
            preg_match_all('/\{([^{}\n]*)\}/', $text, $found);
            foreach (array_unique($found[1]) as $name) {
                if (! isset(self::PLACEHOLDERS[$name]) || ($field === 'subject' && ! self::PLACEHOLDERS[$name][1])) {
                    $problems[$field][] = "{{$name}} cannot be used here. Use a placeholder from the list, or remove the braces.";
                }
            }
        }
        $own = preg_match_all('/(?:^|\n[ \t]*\n)[ \t]*\{message\}[ \t]*(?=\n[ \t]*\n|$)/', trim($body));
        if (substr_count($body, '{message}') !== 1 || $own !== 1) {
            $problems['body'][] = 'The text must contain {message} once, on a line of its own, with an empty line before and after it.';
        }

        return $problems;
    }
}
