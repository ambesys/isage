<?php

namespace Modules\Platform\Pages;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Turns the Markdown that staff write into HTML. HTML, pictures and unusual
 * links are refused when a draft is saved, and removed again when shown.
 */
class PageRenderer
{
    public function html(string $markdown): string
    {
        $html = (new MarkdownConverter($this->environment()))->convert($this->fill($markdown))->getContent();

        foreach (array_keys(PageCatalog::BLOCKS) as $block) {
            $html = str_replace("<p>{{$block}}</p>", view("platform::pages.blocks.{$block}")->render(), $html);
        }

        return $html;
    }

    /** One line of formatted text, without a paragraph around it. */
    public function line(string $markdown): string
    {
        return trim(strip_tags($this->html($markdown), '<strong><em><a><code>'));
    }

    /** Plain text with placeholders, for the home page. Blade escapes the result. */
    public function plain(string $text): string
    {
        return strtr($text, $this->tokens(fn (string $value) => $value));
    }

    /** @return array<int, string> what staff must change before the text can be saved */
    public function problems(string $markdown): array
    {
        $problems = [];
        preg_match_all('/\{([^{}\n]*)\}/', $markdown, $found);
        foreach (array_unique($found[1]) as $name) {
            if (! isset(PageCatalog::PLACEHOLDERS[$name]) && ! isset(PageCatalog::BLOCKS[$name])) {
                $problems[] = "{{$name}} is not a placeholder. Use one from the list, or remove the braces.";
            }
        }
        foreach (array_keys(PageCatalog::BLOCKS) as $block) {
            if (preg_match_all("/\{{$block}\}/", $markdown) !== preg_match_all("/(?:^|\n[ \t]*\n)\{{$block}\}[ \t]*(?=\n[ \t]*\n|$)/", trim($markdown))) {
                $problems[] = "{{$block}} must be on a line of its own, with an empty line before and after it.";
            }
        }

        $document = (new MarkdownParser($this->environment(false)))->parse($this->fill($markdown));
        foreach ($document->iterator() as $node) {
            $problems[] = match (true) {
                $node instanceof HtmlBlock, $node instanceof HtmlInline => 'HTML is not allowed. Use the formatting shown beside the text.',
                $node instanceof Image => 'Pictures cannot be added here.',
                $node instanceof Heading && ! in_array($node->getLevel(), [2, 3], true) => 'Headings start with ## or ###.',
                $node instanceof Link && ! self::linkAllowed($node->getUrl()) => "The link \"{$node->getUrl()}\" is not allowed. Use https://…, mailto:… or a page of this site such as /contact.",
                default => null,
            };
        }

        return array_values(array_unique(array_filter($problems)));
    }

    public static function linkAllowed(string $url): bool
    {
        return preg_match('#^(https://[^\s/]+|mailto:[^\s@]+@[^\s@]+$|/(?![/\\\\])|\#)#i', $url) === 1;
    }

    private function fill(string $markdown): string
    {
        // Every sign in a value is escaped, so a value can never become formatting.
        return strtr($markdown, $this->tokens(fn (string $value) => (string) preg_replace('/([!-\/:-@\[-`{-~])/', '\\\\$1', $value)));
    }

    /**
     * @param  callable(string): string  $prepare
     * @return array<string, string>
     */
    private function tokens(callable $prepare): array
    {
        $tokens = [];
        foreach (PageCatalog::values() as $name => $value) {
            $tokens["{{$name}}"] = $prepare($value);
        }

        return $tokens;
    }

    private function environment(bool $clean = true): Environment
    {
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
        $environment->addExtension(new CommonMarkCoreExtension);
        if ($clean) {
            $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event): void {
                foreach (iterator_to_array($event->getDocument()->iterator(), false) as $node) {
                    if ($node instanceof Image || ($node instanceof Link && (! self::linkAllowed($node->getUrl()) || $this->isClosed($node->getUrl())))) {
                        $this->unwrap($node);
                    } elseif ($node instanceof Link && str_starts_with($node->getUrl(), '/')) {
                        $node->setUrl(url($node->getUrl()));
                    }
                }
            });
        }

        return $environment;
    }

    /** A list that staff closed stays in the text as plain words. */
    private function isClosed(string $url): bool
    {
        return str_starts_with($url, '/') && ! settings()->directoryOpen(trim((string) strtok($url, '?#'), '/'));
    }

    private function unwrap(Node $node): void
    {
        foreach (iterator_to_array($node->children(), false) as $child) {
            $node->insertBefore($child);
        }
        $node->detach();
    }
}
