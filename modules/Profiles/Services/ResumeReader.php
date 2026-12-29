<?php

namespace Modules\Profiles\Services;

use Modules\Integrations\Support\IdentifierTypes;
use Symfony\Component\Intl\Countries;

/**
 * Finds jobs, degrees, awards and links in the lines of a résumé or of LinkedIn's
 * "Save to PDF". It works with fixed rules on our own server. The result is a
 * suggestion that the member checks: a wrong guess is normal, an exception is not.
 *
 * E-mail addresses, phone numbers and postal addresses are left out on purpose.
 *
 * @phpstan-type Line array{text: string, size: float}
 * @phpstan-type Item array{section: string, data: array<string, mixed>, note?: string, incomplete?: bool}
 */
class ResumeReader
{
    public const JANUARY = 'Only the year was given, so we filled in January. Please check the months.';

    private const HEADINGS = [
        'summary' => ['summary', 'professional summary', 'career summary', 'profile', 'professional profile', 'about', 'about me', 'biography'],
        'experience' => ['experience', 'work experience', 'professional experience', 'employment', 'employment history', 'work history', 'career history', 'teaching experience', 'research experience', 'academic experience', 'academic appointments', 'academic positions', 'appointments', 'positions held', 'professional appointments'],
        'education' => ['education', 'academic qualifications', 'qualifications', 'academic background', 'educational qualifications', 'education and training', 'educational background'],
        'awards' => ['awards', 'honors', 'honours', 'honors awards', 'awards and honors', 'awards and honours', 'honors and awards', 'honours and awards', 'grants and awards', 'fellowships and awards', 'awards and achievements', 'achievements'],
        'certifications' => ['certifications', 'certificates', 'licenses and certifications', 'professional certifications'],
        'interests' => ['research interests', 'areas of interest', 'research areas', 'areas of research'],
        'other' => ['contact', 'contact information', 'contact details', 'personal details', 'personal information', 'top skills', 'skills', 'technical skills', 'key skills', 'languages', 'publications', 'selected publications', 'journal articles', 'conference papers', 'conferences', 'presentations', 'patents', 'projects', 'research projects', 'references', 'referees', 'interests', 'hobbies', 'volunteering', 'volunteer experience', 'courses', 'training', 'memberships', 'professional memberships', 'objective', 'declaration', 'service', 'professional service', 'grants', 'students supervised'],
    ];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const DATE = '(?:(?:(?<M>jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]{0,6}\.?,? ?|(?<N>0?[1-9]|1[0-2]) ?[\/.] ?))?(?<Y>(?:19|20)\d{2})';

    private const ORGANIZATION = '/\b(universit\w*|universidad\w*|institut\w*|college|school|academy|hospital|cent(?:er|re)|laborator(?:y|ies)|labs?|council|ministry|foundation|company|corporation|society|agency|bank|group|technologies|solutions|inc|ltd|llc|limited|gmbh|plc|corp|pvt)\b/iu';

    private const JOB = '/\b(professor|lecturer|reader|teacher|instructor|tutor|demonstrator|researcher|scientist|fellow|scholar|postdoc\w*|post-doc\w*|assistant|associate|engineer|developer|analyst|manager|director|head|dean|chair|coordinator|consultant|officer|specialist|technician|librarian|editor|reviewer|intern|trainee|student|candidate|physician|nurse|architect|designer|founder|president|principal|lead|member|advisor|adviser|administrator)\b/iu';

    private const LEVELS = [
        'doctorate' => '/\bph\.? ?d\b|\bdoctor(?:ate|al)?\b|\bd\.? ?phil\b|\bd\.? ?sc\b|\bed\.? ?d\b|\bdba\b/iu',
        'masters' => '/(?i:\bmaster\w*\b|\bm\.? ?(?:sc|tech|phil|ed|eng|com|res|ba|ca|pharm)\b|\bm\.(?:a|s|e)\b)|\b(?:MA|MS|ME)\b/u',
        'bachelors' => '/(?i:\bbachelor\w*\b|\bb\.? ?(?:sc|tech|ed|eng|com|ba|ca|pharm)\b|\bb\.(?:a|s|e)\b)|\b(?:BA|BS|BE|MBBS|LLB)\b/u',
        'diploma' => '/\bdiploma\b|\bcertificate\b/iu',
    ];

    /**
     * @param  list<Line>  $lines
     * @return array{basics: array<string, string>, interests: list<string>, items: list<Item>}
     */
    public function read(array $lines): array
    {
        $all = implode("\n", array_column($lines, 'text'));
        $linkedin = str_contains($all, '(LinkedIn)');
        $parts = $this->sections($lines, $linkedin);

        return [
            'basics' => $this->basics($parts, $linkedin),
            'interests' => $this->interests($parts['interests'] ?? []),
            'items' => [
                ...$this->jobs($linkedin ? $this->linkedinJobs($parts['experience'] ?? []) : $this->otherJobs($parts['experience'] ?? [])),
                ...$this->degrees($parts['education'] ?? [], $linkedin),
                // LinkedIn's PDF gives only names here, without who issued them.
                ...($linkedin ? [] : [...$this->dated('certifications', $parts['certifications'] ?? []), ...$this->dated('awards', $parts['awards'] ?? [])]),
                ...$this->links($all),
            ],
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @return array<string, list<Line>>
     */
    private function sections(array $lines, bool $linkedin): array
    {
        $names = [];
        foreach (self::HEADINGS as $key => $headings) {
            $names += array_fill_keys($headings, $key);
        }
        $largest = $linkedin ? max(array_column($lines, 'size') ?: [0]) : 0;

        $at = 'top';
        $out = [];
        foreach ($lines as $line) {
            $heading = trim((string) preg_replace('/[^\p{L}]+/u', ' ', str_replace('&', ' and ', mb_strtolower($line['text']))));
            if (isset($names[$heading])) {
                $at = $names[$heading];
            } elseif ($largest > 0 && $line['size'] >= $largest) {
                $at = 'top'; // LinkedIn: the name comes after the narrow column
            } else {
                $out[$at][] = $line;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, list<Line>>  $parts
     * @return array<string, string>
     */
    private function basics(array $parts, bool $linkedin): array
    {
        $out = [];
        $about = $this->paragraph(array_column($parts['summary'] ?? [], 'text'));
        if ($about !== '') {
            $out['bio'] = mb_substr($about, 0, 5000);
        }

        $top = array_column($parts['top'] ?? [], 'text');
        foreach (array_slice($top, 0, 8) as $i => $text) {
            foreach (preg_split('/\t|\s[|·•]\s/u', $text) ?: [] as $piece) {
                if ($place = $this->place(trim($piece))) {
                    $out += $place;
                    unset($top[$i]);
                    break 2;
                }
            }
        }
        // Only LinkedIn's PDF has the headline in a known place.
        if ($linkedin && $top !== []) {
            $out['headline'] = mb_substr(implode(' ', $top), 0, 220);
        }

        return $out;
    }

    /** @return array<string, string>|null "Lagos, Nigeria" or "Pune, Maharashtra, India" */
    private function place(string $text): ?array
    {
        $words = array_map('trim', explode(',', $text));
        if (count($words) > 4 || mb_strlen($text) > 100) {
            return null;
        }
        $country = mb_strtolower((string) array_pop($words));
        $codes = array_flip(array_map('mb_strtolower', Countries::getNames('en'))) + ['usa' => 'US', 'united states of america' => 'US', 'uk' => 'GB', 'england' => 'GB', 'scotland' => 'GB', 'uae' => 'AE', 'türkiye' => 'TR', 'turkey' => 'TR', 'south korea' => 'KR'];
        if (! isset($codes[$country])) {
            return null;
        }

        return ['country_code' => (string) $codes[$country]] + ($words !== [] && $words[0] !== '' ? ['city' => $words[0]] : []);
    }

    /**
     * @param  list<Line>  $lines
     * @return list<string>
     */
    private function interests(array $lines): array
    {
        $words = preg_split('/[;,•\n]+/u', implode("\n", array_column($lines, 'text'))) ?: [];
        $words = array_filter(array_map(fn (string $w) => trim($w, " \t.-–"), $words), fn (string $w) => mb_strlen($w) >= 3 && mb_strlen($w) <= 60);

        return array_slice(array_values(array_unique($words)), 0, 15);
    }

    /**
     * LinkedIn: company, then for each position its title, dates and place. The
     * company has a larger font than the title, and the title than the rest.
     *
     * @param  list<Line>  $lines
     * @return list<array<string, mixed>>
     */
    private function linkedinJobs(array $lines): array
    {
        $jobs = [];
        $company = '';
        $header = [];
        foreach ($lines as $i => $line) {
            $range = $this->range($line['text']);
            $before = $lines[$i - 1] ?? null;
            if ($range !== null && $before !== null && $before['size'] > $line['size'] && $header !== []) {
                $title = [];
                while ($header !== [] && end($header)['size'] === $before['size']) {
                    array_unshift($title, array_pop($header)['text']);
                }
                if ($header !== []) {
                    $company = implode(' ', array_column($header, 'text'));
                }
                $jobs[] = ['title' => implode(' ', $title), 'organization' => $company, 'body' => []] + $range;
                $header = [];
            } elseif ($jobs === [] || $this->larger($lines, $i)) {
                if (preg_match('/^\d+ (years?|months?)( \d+ months?)?$/i', $line['text']) !== 1) {
                    $header[] = $line;
                }
            } else {
                $jobs[array_key_last($jobs)]['body'][] = $line['text'];
            }
        }

        return array_map(function (array $job) {
            if ($job['body'] !== [] && mb_strlen($job['body'][0]) <= 80 && ($this->place($job['body'][0]) !== null || preg_match('/^[^.!?:]+, [^.!?:]+$/u', $job['body'][0]) === 1)) {
                array_shift($job['body']);
            }

            return $job;
        }, $jobs);
    }

    /**
     * Whether this line is part of a company or a title: larger than the dates that follow.
     *
     * @param  list<Line>  $lines
     */
    private function larger(array $lines, int $i): bool
    {
        foreach (array_slice($lines, $i + 1, 6) as $next) {
            if ($this->range($next['text']) !== null) {
                return $lines[$i]['size'] > $next['size'];
            }
        }

        return false;
    }

    /**
     * Other résumés: every date range is one job. Its title and employer are on the
     * same line, on the lines just above, or on the line below.
     *
     * @param  list<Line>  $lines
     * @return list<array<string, mixed>>
     */
    private function otherJobs(array $lines): array
    {
        $texts = array_column($lines, 'text');
        $jobs = [];
        $free = 0; // the first line that no job uses yet
        foreach ($texts as $i => $text) {
            $range = $this->range($text);
            if ($range === null) {
                continue;
            }
            $rest = $this->withoutDates($text);
            $header = $rest === '' ? [] : [$rest];
            $from = $i;
            $to = $i;
            while (count($header) < 2 && $from > $free && $from > $i - 2 && $this->isHeader($texts[$from - 1])) {
                // With text on the line of the dates, the line above counts only if it adds the missing half.
                if ($rest !== '' && $this->complete($header, $texts[$from - 1]) === false) {
                    break;
                }
                array_unshift($header, $texts[--$from]);
            }
            while (count($header) < 2 && isset($texts[$to + 1]) && $this->isHeader($texts[$to + 1]) && $this->range($texts[$to + 1]) === null) {
                $header[] = $texts[++$to];
            }
            if ($jobs !== []) {
                $jobs[array_key_last($jobs)]['body'] = array_slice($texts, $free, max(0, $from - $free));
            }
            $free = $to + 1;
            $jobs[] = [...$this->titleAndEmployer($header), 'body' => [], ...$range];
        }
        if ($jobs !== []) {
            $jobs[array_key_last($jobs)]['body'] = array_slice($texts, $free);
        }

        return $jobs;
    }

    private function isHeader(string $text): bool
    {
        return mb_strlen($text) <= 120 && preg_match('/^[•●▪◦*\-–‣·]|[.;:]$/u', $text) !== 1;
    }

    /** @param list<string> $header */
    private function complete(array $header, string $line): bool
    {
        $have = implode(' ', $header);

        return (preg_match(self::JOB, $have) !== 1 && preg_match(self::JOB, $line) === 1)
            || (preg_match(self::ORGANIZATION, $have) !== 1 && preg_match(self::ORGANIZATION, $line) === 1);
    }

    /**
     * @param  list<string>  $header
     * @return array{title: string, organization: string}
     */
    private function titleAndEmployer(array $header): array
    {
        $split = fn (string $how, array $texts): array => array_values(array_filter(array_map(fn (string $t) => trim($t, " \t,|·-–—"), array_merge(...array_map(fn (string $t) => preg_split($how, $t) ?: [], $texts ?: [''])))));
        $parts = $split('/\t|\s[|·–—-]\s|\sat\s|\s@\s/u', $header);
        if (count($parts) < 2 || $this->index($parts, self::JOB) === $this->index($parts, self::ORGANIZATION)) {
            $parts = $split('/,\s/u', $parts);
        }

        $title = $this->index($parts, self::JOB, self::ORGANIZATION) ?? $this->index($parts, self::JOB);
        $employer = $this->index($parts, self::ORGANIZATION, self::JOB) ?? $this->index($parts, self::ORGANIZATION);
        if ($title === null) {
            $title = $employer === 0 && count($parts) > 1 ? 1 : 0;
        }
        if ($employer === null || $employer === $title) {
            $employer = $title === 0 ? 1 : 0;
        }

        return ['title' => $parts[$title] ?? '', 'organization' => $parts[$employer] ?? ''];
    }

    /** @param list<string> $parts */
    private function index(array $parts, string $with, ?string $without = null): ?int
    {
        foreach ($parts as $i => $part) {
            if (preg_match($with, $part) === 1 && ($without === null || preg_match($without, $part) !== 1)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $jobs
     * @return list<Item>
     */
    private function jobs(array $jobs): array
    {
        $out = [];
        foreach ($jobs as $job) {
            $title = mb_substr($job['title'], 0, 200);
            if ($title === '') {
                continue;
            }
            $dates = ['start_date' => $job['start'], 'end_date' => $job['end'], 'is_current' => $job['current']];
            $organization = $this->organization($job['organization']);
            // A position held now is a current affiliation. Everything else is experience.
            $item = $job['current'] && $job['organization'] !== ''
                ? ['section' => 'affiliations', 'data' => ['organization' => $organization, 'department' => null, 'position_title' => $title] + $dates]
                : ['section' => 'experience', 'data' => ['experience_type' => $this->kind($title), 'title' => $title, 'organization' => $organization] + $dates + ['description' => mb_substr($this->paragraph($job['body']), 0, 2000) ?: null]];
            $out[] = $item + ($job['guessed'] ? ['note' => self::JANUARY] : []);
        }

        return $out;
    }

    public function kind(string $title): string
    {
        return match (true) {
            preg_match('/\b(editor|editorial)\b/i', $title) === 1 => 'editorial',
            preg_match('/\b(reviewer|referee)\b/i', $title) === 1 => 'reviewing',
            preg_match('/\b(professor|lecturer|teacher|teaching|instructor|tutor)\b/i', $title) === 1 => 'teaching',
            preg_match('/\b(research\w*|postdoc\w*|scientist)\b/i', $title) === 1 => 'research',
            preg_match('/\bconsultant\b/i', $title) === 1 => 'consulting',
            default => 'employment',
        };
    }

    /**
     * @param  list<Line>  $lines
     * @return list<Item>
     */
    private function degrees(array $lines, bool $linkedin): array
    {
        if ($lines === []) {
            return [];
        }
        $isSchool = fn (string $t) => preg_match(self::ORGANIZATION, $t) === 1 && $this->level($t) === null;
        $schoolFirst = $linkedin || $isSchool($lines[0]['text']);
        $small = min(array_column($lines, 'size'));

        $entries = [];
        $wasStart = false;
        foreach ($lines as $line) {
            $start = match (true) {
                $linkedin => $line['size'] > $small,
                $schoolFirst => $isSchool($line['text']),
                default => $this->level($line['text']) !== null,
            };
            if ($start && ! ($linkedin && $wasStart)) {
                $entries[] = ['school' => $schoolFirst ? $line['text'] : '', 'rest' => $schoolFirst ? [] : [$line['text']]];
            } elseif ($start) {
                $entries[array_key_last($entries)]['school'] .= ' '.$line['text'];
            } elseif ($entries !== []) {
                $entries[array_key_last($entries)]['rest'][] = $line['text'];
            }
            $wasStart = $start;
        }

        $out = [];
        foreach ($entries as $entry) {
            $text = implode($linkedin ? ' ' : "\n", array_slice($entry['rest'], 0, 4));
            preg_match_all('/\b(?:19|20)\d{2}\b/', $entry['school'].' '.$text, $years);
            $years = array_slice($years[0], 0, 2);
            $parts = preg_split($linkedin ? '/\s·\s/u' : '/\n|\t|\s[|·–—]\s/u', $text) ?: [];
            $parts = array_values(array_filter(array_map(fn (string $p) => $this->withoutDates($p), $parts)));
            $degree = $parts[$this->indexOfDegree($parts)] ?? '';
            $school = $this->withoutDates($entry['school']);
            if ($school === '') {
                $pieces = array_merge(...array_map(fn (string $p) => $isSchool($p) ? [$p] : (preg_split('/,\s/u', $p) ?: []), $parts ?: ['']));
                $school = $pieces[$this->index($pieces, self::ORGANIZATION) ?? -1] ?? '';
                $degree = trim(str_replace($school, '', $degree), ' ,');
            }
            if ($degree === '' && $school === '') {
                continue;
            }
            $split = preg_match('/^(.{2,80}?)(?:,\s+|\s+in\s+)(.+)$/su', $degree, $m) === 1 ? [$m[1], $m[2]] : [$degree, null];
            $out[] = ['section' => 'qualifications', 'data' => [
                'degree_level' => $this->level($degree) ?? 'other',
                'degree_name' => mb_substr(trim($split[0]), 0, 200),
                'field_of_study' => $split[1] === null ? null : mb_substr(trim($split[1], ' ,.'), 0, 200),
                'institution' => $this->organization($school),
                'country_code' => null,
                'start_year' => count($years) === 2 ? (int) $years[0] : null,
                'end_year' => $years === [] ? null : (int) end($years),
                'thesis_title' => null,
            ]];
        }

        return $out;
    }

    /** @param list<string> $parts */
    private function indexOfDegree(array $parts): int
    {
        foreach ($parts as $i => $part) {
            if ($this->level($part) !== null) {
                return $i;
            }
        }

        return 0;
    }

    public function level(string $text): ?string
    {
        foreach (self::LEVELS as $level => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $level;
            }
        }

        return null;
    }

    /**
     * Awards and certifications: one line each, with a year.
     *
     * @param  list<Line>  $lines
     * @return list<Item>
     */
    private function dated(string $section, array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(?:19|20)\d{2}\b/', $line['text'], $year) !== 1) {
                continue;
            }
            $text = trim((string) preg_replace('/^[•●▪◦*\-–‣·]\s*/u', '', $this->withoutDates($line['text'])));
            $parts = array_values(array_filter(array_map(fn (string $p) => trim($p, ' ,.'), preg_split('/\t|,\s|\s[|·–—-]\s/u', $text) ?: [])));
            if ($parts === [] || ($section === 'certifications' && ! isset($parts[1]))) {
                continue;
            }
            $name = mb_substr($parts[0], 0, 200);
            $by = isset($parts[1]) ? mb_substr($parts[1], 0, 200) : null;
            $out[] = ['section' => $section, 'data' => $section === 'awards'
                ? ['title' => $name, 'awarding_body' => $by, 'year' => (int) $year[0], 'description' => null]
                : ['name' => $name, 'issuer' => $by, 'issued_on' => null, 'expires_on' => null, 'credential_url' => null]];
        }

        return $out;
    }

    /** @return list<Item> */
    public function links(string $text): array
    {
        $text = str_replace("-\n", '-', $text); // a long address that goes on in the next line
        $types = IdentifierTypes::person();
        $out = [];
        foreach ([
            'orcid' => '/\b\d{4}-\d{4}-\d{4}-\d{3}[\dX]\b/',
            'google_scholar' => '~scholar\.google\.[a-z.]+/citations\?[^\s)]*user=[\w-]+~i',
            'linkedin' => '~linkedin\.com/in/[\w%-]+~iu',
            'github' => '~github\.com/[\w-]+~i',
            'researchgate' => '~researchgate\.net/profile/[\w-]+~i',
        ] as $type => $pattern) {
            if (preg_match($pattern, $text, $m) !== 1) {
                continue;
            }
            $value = $type === 'orcid' ? $m[0] : 'https://'.($type === 'linkedin' || $type === 'researchgate' ? 'www.' : '').$m[0];
            if ($types->has($type) && $types->normalise($type, $value) !== null) {
                $out[] = ['section' => 'links', 'data' => ['type' => $type, 'value' => $value, 'label' => null, 'visibility' => 'public']];
            }
        }

        return $out;
    }

    /** @return array{start: ?string, end: ?string, current: bool, guessed: bool}|null */
    private function range(string $text): ?array
    {
        $names = fn (string $n) => str_replace(['<M>', '<N>', '<Y>'], ["<M{$n}>", "<N{$n}>", "<Y{$n}>"], self::DATE);
        $pattern = '/(?<![\d\/])'.$names('1').'\s*(?:-|–|—|−|to|until|till)\s*(?:(?<now>present|current|now|today|ongoing|date|till date)\b|'.$names('2').'(?!\d))/iu';
        if (preg_match($pattern, $text, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        $month = fn (string $n) => $m['Y'.$n] === null ? null : sprintf('%s-%02d', $m['Y'.$n], $m['M'.$n] !== null ? self::MONTHS[mb_strtolower($m['M'.$n])] : (int) ($m['N'.$n] ?? 1));

        return ['start' => $month('1'), 'end' => $month('2'), 'current' => $m['now'] !== null,
            'guessed' => ($m['M1'] ?? $m['N1']) === null || ($m['now'] === null && ($m['M2'] ?? $m['N2']) === null)];
    }

    private function withoutDates(string $text): string
    {
        $date = str_replace(['?<M>', '?<N>', '?<Y>'], '?:', self::DATE);
        $end = '(?:present|current|now|today|ongoing|till date|date|'.$date.')';
        $text = (string) preg_replace(['/\(?\s*'.$date.'\s*(?:-|–|—|−|to|until|till)\s*'.$end.'\s*\)?/iu', '/\(\d+ (?:years?|months?)[^)]*\)/i', '/\(?\b'.$date.'\b\)?/iu', '/\(\s*\)/'], ' ', $text);

        return trim((string) preg_replace('/ {2,}/', ' ', $text), " \t,|·-–—:");
    }

    /** @return array{ulid: null, ror_id: null, name: string} */
    private function organization(string $name): array
    {
        return ['ulid' => null, 'ror_id' => null, 'name' => mb_substr(trim($name), 0, 300)];
    }

    /** @param list<string> $lines */
    private function paragraph(array $lines): string
    {
        $out = '';
        foreach ($lines as $line) {
            $new = $out === '' || preg_match('/^[•●▪◦*‣]/u', $line) === 1;
            $out .= ($out === '' ? '' : ($new ? "\n" : ' ')).$line;
        }

        return $out;
    }
}
