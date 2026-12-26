<?php

namespace Modules\Search\Sitemaps;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Ready-made sitemap files. A run writes its own folder and then changes one
 * pointer, so crawlers never get half of a run.
 */
class SitemapFiles
{
    /** Search engines accept 50,000. Smaller files need less memory. */
    public const PER_FILE = 10000;

    private const POINTER = 'sitemaps/current.json';

    public function __construct(private readonly SitemapSources $sources) {}

    /** @return array<string, int> type => number of addresses */
    public function build(int $perFile = self::PER_FILE): array
    {
        $disk = $this->disk();
        $run = 'sitemaps/'.now()->format('YmdHis').'-'.bin2hex(random_bytes(3));
        $counts = [];
        $names = [];

        foreach ($this->sources->all() as $type => $addresses) {
            $counts[$type] = 0;
            $part = [];
            $write = function () use (&$part, &$names, $type, $run, $disk): void {
                $name = $type.'-'.(count(array_filter($names, fn (string $n) => str_starts_with($n, $type.'-'))) + 1);
                $disk->put("{$run}/{$name}.xml", $this->xml('urlset', 'url', $part));
                $names[] = $name;
                $part = [];
            };
            foreach ($addresses() as $address) {
                $part[] = $address;
                $counts[$type]++;
                if (count($part) === $perFile) {
                    $write();
                }
            }
            if ($part !== []) {
                $write();
            }
        }

        $now = now()->toAtomString();
        $disk->put("{$run}/index.xml", $this->xml('sitemapindex', 'sitemap', array_map(fn (string $n) => [route('sitemaps.show', $n), $now], $names)));
        $disk->put(self::POINTER, json_encode(['folder' => $run, 'built_at' => $now, 'counts' => $counts], JSON_THROW_ON_ERROR));
        $this->removeExcept($run);

        return $counts;
    }

    public function clear(): void
    {
        $this->disk()->delete(self::POINTER);
        $this->removeExcept(null);
    }

    /** One file of the last complete run, or null. */
    public function read(string $name): ?string
    {
        $folder = $this->current()['folder'] ?? null;

        return $folder === null ? null : $this->disk()->get("{$folder}/{$name}.xml");
    }

    /** @return array{folder: string, built_at: string, counts: array<string, int>}|null */
    public function current(): ?array
    {
        $json = $this->disk()->get(self::POINTER);

        return $json === null ? null : json_decode($json, true);
    }

    private function removeExcept(?string $run): void
    {
        foreach ($this->disk()->directories('sitemaps') as $folder) {
            if ($folder !== $run) {
                $this->disk()->deleteDirectory($folder);
            }
        }
    }

    /** @param array<int, array{0: string, 1: string|null}> $entries */
    private function xml(string $root, string $element, array $entries): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<{$root} xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($entries as [$url, $changed]) {
            $xml .= "<{$element}><loc>".htmlspecialchars($url, ENT_XML1 | ENT_QUOTES).'</loc>'.($changed !== null ? "<lastmod>{$changed}</lastmod>" : '')."</{$element}>\n";
        }

        return $xml."</{$root}>\n";
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
