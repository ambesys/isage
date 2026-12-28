<?php

namespace Modules\Publications\Tools;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Integrations\Support\Doi;

/**
 * One reference in the common styles. It works with what the visitor sees in
 * the form, so every value can be corrected there first.
 *
 * Text styles return HTML: everything is escaped, and only <i> is added.
 */
final class Citation
{
    public const TYPES = [
        'journal_article' => 'Journal article', 'book' => 'Book', 'book_chapter' => 'Book chapter', 'conference_paper' => 'Conference paper',
        'report' => 'Report', 'thesis' => 'Thesis', 'preprint' => 'Preprint', 'dataset' => 'Dataset', 'software' => 'Software', 'web_page' => 'Web page', 'other' => 'Other',
    ];

    private const APA_LABELS = ['dataset' => 'Data set', 'software' => 'Computer software', 'preprint' => 'Preprint'];

    private const BIBTEX = ['journal_article' => 'article', 'book' => 'book', 'book_chapter' => 'incollection', 'conference_paper' => 'inproceedings'];

    private const RIS = [
        'journal_article' => 'JOUR', 'book' => 'BOOK', 'book_chapter' => 'CHAP', 'conference_paper' => 'CPAPER', 'report' => 'RPRT', 'thesis' => 'THES',
        'preprint' => 'UNPB', 'dataset' => 'DATA', 'software' => 'COMP', 'web_page' => 'ELEC', 'other' => 'GEN',
    ];

    /** @var list<array{family: string, given: string}> given is empty for an organization or a single name */
    private array $authors;

    /** @param  array<string, string|null>  $data  type, title, authors (one per line), year, container, volume, issue, pages, publisher, doi, url, accessed */
    public function __construct(private readonly array $data)
    {
        $lines = array_filter(array_map(trim(...), preg_split('/\R/u', (string) ($data['authors'] ?? '')) ?: []), fn (string $l) => $l !== '');
        $this->authors = array_values(array_map(function (string $line) {
            [$family, $given] = array_pad(array_map(trim(...), explode(',', $line, 2)), 2, '');

            return ['family' => $family, 'given' => $given];
        }, $lines));
    }

    /** @return array{styles: array<string, string>, files: array<string, string>} */
    public function all(): array
    {
        return [
            'styles' => ['APA (7th edition)' => $this->apa(), 'MLA (9th edition)' => $this->mla(), 'Vancouver' => $this->vancouver()],
            'files' => ['BibTeX' => $this->bibtex(), 'RIS (EndNote, Mendeley, Zotero)' => $this->ris()],
        ];
    }

    private function apa(): string
    {
        $names = array_map(fn (array $a) => $a['given'] === '' ? $a['family'] : $a['family'].', '.$this->initials($a['given'], ' ', '.'), $this->authors);
        if (count($names) > 20) {
            $names = [...array_slice($names, 0, 19), '… '.end($names)];
            $authors = implode(', ', $names);
        } else {
            $last = array_pop($names);
            $authors = $names === [] ? (string) $last : implode(', ', $names).', & '.$last;
        }
        $year = '('.($this->get('year') ?? 'n.d.').').';

        $inside = $this->isPart() && $this->get('container') !== null;
        $label = $this->type() === 'thesis' ? implode(', ', array_filter(['Thesis', $this->get('publisher')])) : self::APA_LABELS[$this->type()] ?? null;
        $title = $inside ? $this->e($this->get('title')) : $this->i($this->get('title'));
        $title = $this->end($label === null ? $title : $title.' ['.$this->e($label).']');

        $parts = $authors === '' ? [$title, $year] : [$this->end($this->e($authors)), $year, $title];
        $pages = $this->pages();
        if ($this->type() === 'journal_article' && $inside) {
            $volume = $this->get('volume') === null ? '' : $this->i($this->get('volume'));
            $issue = $this->get('issue') === null ? '' : '('.$this->e($this->get('issue')).')';
            $article = $pages !== null && ! preg_match('/^\d/', $pages) ? 'Article '.$pages : $pages;
            $parts[] = implode(', ', array_filter([$this->i($this->get('container')), $volume.$issue, $this->e($article)], filled(...))).'.';
        } elseif ($inside) {
            $parts[] = 'In '.$this->i($this->get('container')).($pages === null ? '' : ' ('.$this->e($this->pp($pages)).')').'.';
            $parts[] = $this->publisher();
        } else {
            $parts[] = $this->get('container') === null ? null : $this->end($this->e($this->get('container')));
            $parts[] = $this->type() === 'thesis' ? null : $this->publisher();
        }

        return $this->join([...$parts, $this->e($this->link())]);
    }

    private function mla(): string
    {
        $full = fn (array $a) => trim($a['given'].' '.$a['family']);
        $first = $this->authors[0] ?? null;
        $authors = $first === null ? null : implode(', ', array_filter([$first['family'], $first['given']], filled(...)));
        $authors = match (true) {
            count($this->authors) === 2 => $authors.', and '.$full($this->authors[1]),
            count($this->authors) > 2 => $authors.', et al',
            default => $authors,
        };

        $inside = $this->get('container') !== null;
        $title = $inside ? '“'.$this->end($this->e($this->get('title'))).'”' : $this->end($this->i($this->get('title')));
        $pages = $this->pages();
        $rest = array_filter([
            $inside ? $this->i($this->get('container')) : null,
            $this->get('volume') === null ? null : 'vol. '.$this->e($this->get('volume')),
            $this->get('issue') === null ? null : 'no. '.$this->e($this->get('issue')),
            $this->type() === 'journal_article' || $this->samePublisher() ? null : $this->e($this->get('publisher')),
            $this->e($this->get('year')),
            $pages === null ? null : $this->e($this->pp($pages)),
            $this->e($this->link()),
        ], filled(...));
        $accessed = $this->accessed();

        return $this->join([
            $authors === null ? null : $this->end($this->e($authors)), $title, $rest === [] ? null : implode(', ', $rest).'.',
            $accessed === null ? null : 'Accessed '.$accessed->format('j M Y').'.',
        ]);
    }

    private function vancouver(): string
    {
        $names = array_map(fn (array $a) => trim($a['family'].' '.$this->initials($a['given'], '', '', 2)), $this->authors);
        $authors = implode(', ', count($names) > 6 ? [...array_slice($names, 0, 6), 'et al'] : $names);
        $year = $this->get('year');
        $pages = $this->pages();
        $online = $this->type() === 'web_page';
        $title = $this->end($this->e($this->get('title')).($online ? ' [Internet]' : ''));
        $parts = [$authors === '' ? null : $this->end($this->e($authors)), $title];

        if ($this->type() === 'journal_article') {
            $parts[] = $this->get('container') === null ? null : $this->end($this->e($this->get('container')));
            $volume = $this->get('volume').($this->get('issue') === null ? '' : '('.$this->get('issue').')');
            $where = $year.($volume === '' ? '' : ($year === null ? '' : ';').$volume).($pages === null ? '' : ':'.$pages);
            $parts[] = $where === '' ? null : $this->e($where).'.';
        } else {
            $parts[] = $this->get('container') === null ? null : ($this->isPart() ? 'In: ' : '').$this->end($this->e($this->get('container')));
            $parts[] = $this->end($this->e(implode('; ', array_filter([$this->samePublisher() ? null : $this->get('publisher'), $year], filled(...)))));
            $accessed = $this->accessed();
            $parts[] = $accessed === null ? null : '[cited '.$accessed->format('Y M j').'].';
            $parts[] = $pages === null ? null : $this->e('p. '.$pages).'.';
        }
        $parts[] = $this->get('doi') !== null ? 'doi:'.$this->e($this->get('doi')) : ($this->link() === null ? null : 'Available from: '.$this->e($this->link()));

        return $this->join($parts);
    }

    private function bibtex(): string
    {
        $type = $this->type();
        $names = array_map(fn (array $a) => $a['given'] === '' ? '{'.$this->tex($a['family']).'}' : $this->tex($a['family'].', '.$a['given']), $this->authors);
        $word = Str::lower((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($this->authors[0]['family'] ?? Str::before((string) $this->get('title'), ' '))));
        $container = ['journal_article' => 'journal', 'book_chapter' => 'booktitle', 'conference_paper' => 'booktitle'][$type] ?? 'howpublished';
        $fields = [
            'author' => implode(' and ', $names),
            'title' => '{'.$this->tex($this->get('title')).'}', // the inner braces keep capitals
            $container => $this->tex($this->get('container')),
            'year' => $this->tex($this->get('year')), 'volume' => $this->tex($this->get('volume')), 'number' => $this->tex($this->get('issue')),
            'pages' => $this->tex(str_replace('–', '--', (string) $this->pages())), 'publisher' => $this->tex($this->get('publisher')),
            'doi' => $this->tex($this->get('doi')), 'url' => $this->get('doi') === null ? $this->tex($this->get('url')) : '',
            'note' => isset(self::BIBTEX[$type]) || $type === 'other' ? '' : self::TYPES[$type],
        ];
        $lines = [];
        foreach (array_filter($fields, filled(...)) as $name => $value) {
            $lines[] = "  {$name} = {{$value}}";
        }

        return '@'.(self::BIBTEX[$type] ?? 'misc').'{'.($word ?: 'reference').$this->get('year').",\n".implode(",\n", $lines)."\n}";
    }

    private function ris(): string
    {
        [$start, $end] = array_pad(explode('–', (string) $this->pages(), 2), 2, null);
        $rows = [['TY', self::RIS[$this->type()]]];
        foreach ($this->authors as $a) {
            $rows[] = ['AU', implode(', ', array_filter([$a['family'], $a['given']], filled(...)))];
        }
        array_push($rows, ['TI', $this->get('title')], ['T2', $this->get('container')], ['PY', $this->get('year')], ['VL', $this->get('volume')], ['IS', $this->get('issue')],
            ['SP', $start], ['EP', $end], ['PB', $this->get('publisher')], ['DO', $this->get('doi')], ['UR', $this->link()], ['Y2', $this->accessed()?->format('Y/m/d')]);

        return implode("\n", array_map(fn (array $r) => $r[0].'  - '.$r[1], array_filter($rows, fn (array $r) => filled($r[1]))))."\nER  - ";
    }

    private function type(): string
    {
        return (string) $this->data['type'];
    }

    /** One line, whatever was typed. Otherwise a value could add its own lines to a RIS file. */
    private function get(string $key): ?string
    {
        $value = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', (string) ($this->data[$key] ?? '')));

        return $value === '' ? null : $value;
    }

    private function isPart(): bool
    {
        return in_array($this->type(), ['journal_article', 'book_chapter', 'conference_paper'], true);
    }

    private function samePublisher(): bool
    {
        $publisher = mb_strtolower((string) $this->get('publisher'));

        return $publisher === mb_strtolower((string) $this->get('container')) || (count($this->authors) === 1 && $publisher === mb_strtolower(trim($this->authors[0]['given'].' '.$this->authors[0]['family'])));
    }

    private function publisher(): ?string
    {
        return $this->get('publisher') === null || $this->samePublisher() ? null : $this->end($this->e($this->get('publisher')));
    }

    private function pages(): ?string
    {
        $pages = $this->get('pages');

        return $pages === null ? null : preg_replace('/(?<=\d)\s*[-‐‑–—]+\s*(?=\w)/u', '–', $pages);
    }

    private function pp(string $pages): string
    {
        return (preg_match('/[–,]/u', $pages) ? 'pp. ' : 'p. ').$pages;
    }

    private function link(): ?string
    {
        return $this->get('doi') !== null ? Doi::url((string) $this->get('doi')) : $this->get('url');
    }

    private function accessed(): ?CarbonImmutable
    {
        return $this->get('accessed') === null || $this->get('doi') !== null ? null : CarbonImmutable::parse((string) $this->get('accessed'));
    }

    /** "Jean-Paul Marie" becomes "J.-P. M." or "JP". */
    private function initials(string $given, string $between, string $after, int $max = 10): string
    {
        $words = array_slice(array_values(array_filter(preg_split('/[\s.]+/u', $given) ?: [], filled(...))), 0, $max);

        return implode($between, array_map(function (string $word) use ($after) {
            $letters = array_map(fn (string $w) => mb_strtoupper(mb_substr($w, 0, 1)).$after, array_filter(preg_split('/[-‐‑]/u', $word) ?: [], filled(...)));

            return implode($after === '' ? '' : '-', $letters);
        }, $words));
    }

    private function e(?string $text): string
    {
        return e((string) $text);
    }

    private function i(?string $text): string
    {
        return '<i>'.$this->e($text).'</i>';
    }

    /** Ends with a full stop, unless the text already ends with a mark. */
    private function end(string $html): string
    {
        return $html === '' || preg_match('/[.?!](?:<\/i>)?$/u', $html) ? $html : $html.'.';
    }

    /** @param  array<int, string|null>  $parts */
    private function join(array $parts): string
    {
        return implode(' ', array_filter($parts, filled(...)));
    }

    private function tex(?string $text): string
    {
        return strtr((string) $text, ['\\' => '\textbackslash{}', '{' => '\{', '}' => '\}', '&' => '\&', '%' => '\%', '$' => '\$', '#' => '\#', '_' => '\_', '~' => '\textasciitilde{}', '^' => '\textasciicircum{}']);
    }
}
