<?php

namespace Modules\Organizations\Domains;

/**
 * Reads the Public Suffix List (publicsuffix.org, MPL 2.0), kept unchanged in
 * resources/data. It tells where the part that somebody registered begins:
 * "example.ac.uk" in "chem.example.ac.uk".
 */
class PublicSuffixList
{
    private ?string $list = null;

    /** "registry" for a suffix like ac.uk, "private" for one that its owner put on the list, or null. */
    public function kind(string $domain): ?string
    {
        $domain = $this->unicode($domain);
        $parts = explode('.', $domain);
        if ($this->section('!'.$domain) !== null) {
            return null;
        }

        return $this->section($domain)
            ?? (count($parts) > 1 ? $this->section('*.'.implode('.', array_slice($parts, 1))) : 'registry'); // an unlisted top level counts as a suffix
    }

    /** The registered domain above this host, or null when the host is a suffix itself. */
    public function registrable(string $host): ?string
    {
        $parts = explode('.', $host);
        foreach (array_keys($parts) as $i) {
            $suffix = implode('.', array_slice($parts, $i));
            if ($this->section('!'.$this->unicode($suffix)) !== null) {
                return $suffix; // an exception to a wildcard rule: registered itself
            }
            if ($this->kind($suffix) !== null) {
                return $i === 0 ? null : implode('.', array_slice($parts, $i - 1));
            }
        }

        return null;
    }

    private function section(string $rule): ?string
    {
        $this->list ??= str_replace("\r", '', (string) file_get_contents(__DIR__.'/../resources/data/public_suffix_list.dat'));
        $at = strpos($this->list, "\n{$rule}\n");

        return match (true) {
            $at === false => null,
            $at < (int) strpos($this->list, '===BEGIN PRIVATE DOMAINS===') => 'registry',
            default => 'private',
        };
    }

    /** The list writes names in their own script. */
    private function unicode(string $domain): string
    {
        return str_contains($domain, 'xn--') ? (idn_to_utf8($domain) ?: $domain) : $domain;
    }
}
