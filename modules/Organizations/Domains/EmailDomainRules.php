<?php

namespace Modules\Organizations\Domains;

/** What can never confirm an affiliation, whoever says it belongs to the institution (PRD 5.1). */
class EmailDomainRules
{
    public function __construct(private readonly PublicSuffixList $suffixes) {}

    /** Why nobody can use this domain, or null. */
    public function refusal(string $domain): ?string
    {
        $labels = explode('.', $domain);
        foreach (array_keys($labels) as $i) {
            if (in_array(implode('.', array_slice($labels, $i)), config('email_domains.shared_hosting', []), true)) {
                return 'Addresses at shared or free hosting services cannot confirm an affiliation.';
            }
        }

        return match (true) {
            $this->suffixes->kind($domain) === 'registry' => 'This domain is shared by many organizations, so it cannot confirm an affiliation.',
            array_intersect($labels, config('email_domains.alumni_labels', [])) !== [] => 'Alumni addresses cannot confirm a current affiliation.',
            default => null,
        };
    }

    /** Does an address at $domain belong to the institution that uses $accepted? */
    public function covers(string $accepted, string $domain): bool
    {
        if ($this->refusal($accepted) !== null || $this->refusal($domain) !== null) {
            return false;
        }

        // A few universities put their own domain on the suffix list, because
        // others can register names below it. Only the domain itself counts then.
        return $domain === $accepted
            || ($this->suffixes->kind($accepted) === null && str_ends_with($domain, '.'.$accepted));
    }
}
