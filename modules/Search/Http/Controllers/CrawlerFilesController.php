<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Response;
use Modules\Search\Sitemaps\SitemapFiles;

/** /robots.txt and the sitemaps. */
class CrawlerFilesController
{
    /**
     * Not listed on purpose: directories of members and other "noindex" pages.
     * A crawler has to open a page to see that it must leave it out.
     */
    private const CLOSED = ['/app/', '/admin/', '/api/', '/search', '/login', '/join', '/*?*sort='];

    public function robots(SitemapFiles $files): Response
    {
        if (! site_indexable()) {
            // Every page says "noindex". Crawlers must be able to read that.
            return $this->text("User-agent: *\nDisallow:\n");
        }

        $lines = ['User-agent: *', ...array_map(fn (string $path) => 'Disallow: '.$path, self::CLOSED), ''];
        foreach (['ai_training', 'ai_answers'] as $group) {
            if (! settings('seo.allow_'.$group)) {
                array_push($lines, ...array_map(fn (string $name) => 'User-agent: '.$name, config('crawlers.'.$group)), ...['Disallow: /', '']);
            }
        }
        if ($files->current() !== null) {
            $lines[] = 'Sitemap: '.route('sitemaps.index');
        }

        return $this->text(rtrim(implode("\n", $lines))."\n");
    }

    public function sitemap(SitemapFiles $files, string $name = 'index'): Response
    {
        $xml = site_indexable() ? $files->read($name) : null;
        abort_if($xml === null, 404);

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }

    private function text(string $text): Response
    {
        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
