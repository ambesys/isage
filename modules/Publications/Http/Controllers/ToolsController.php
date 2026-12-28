<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Modules\Integrations\Registries\PublicationRegistry;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Support\Doi;
use Modules\Publications\Tools\Citation;
use Modules\Publications\Tools\HIndex;
use Modules\Shared\Support\ClientNetwork;

/**
 * Free tools for everyone (PRD, "Free tools"). Nothing a visitor types is
 * stored: every answer is the page itself, never a redirect, because a
 * redirect would keep the input in the session.
 */
class ToolsController
{
    /** Lookups a minute for all visitors together, so that members' own lookups always have room below the registry's limit. */
    private const LOOKUPS = 20;

    public function index(): Response
    {
        return response()->view('publications::tools.index');
    }

    public function hIndex(Request $request): Response
    {
        $text = $request->isMethod('post') && is_string($request->input('citations')) ? $request->input('citations') : '';
        $numbers = $request->isMethod('post') ? HIndex::read(mb_substr($text, 0, 60000)) : null;

        return $this->page('publications::tools.h-index', $request, [
            'text' => $text, 'result' => is_array($numbers) ? HIndex::of($numbers) : null,
        ], is_string($numbers) ? ['citations' => [$numbers]] : []);
    }

    public function citation(Request $request, PublicationRegistry $registry): Response
    {
        $empty = array_fill_keys(['title', 'authors', 'year', 'container', 'volume', 'issue', 'pages', 'publisher', 'doi', 'url', 'accessed'], null) + ['type' => 'journal_article'];
        if (! $request->isMethod('post')) {
            return $this->page('publications::tools.citation', $request, ['values' => $empty]);
        }
        if ($request->has('lookup')) {
            return $this->fromDoi($request, $registry, $empty);
        }

        $values = array_map(fn ($v) => is_string($v) ? $v : null, $request->only(array_keys($empty))) + $empty;
        $doi = filled($values['doi']) ? Doi::normalise((string) $values['doi']) : null;
        $validator = Validator::make($values, [
            'type' => ['required', Rule::in(array_keys(Citation::TYPES))],
            'title' => ['required', 'string', 'max:1000'],
            'authors' => ['nullable', 'string', 'max:200000'],
            'year' => ['nullable', 'regex:/^\d{4}$/'],
            'container' => ['nullable', 'string', 'max:500'],
            'volume' => ['nullable', 'string', 'max:50'], 'issue' => ['nullable', 'string', 'max:50'], 'pages' => ['nullable', 'string', 'max:50'],
            'publisher' => ['nullable', 'string', 'max:300'],
            'doi' => ['nullable', fn (string $a, mixed $v, \Closure $fail) => $doi === null ? $fail('This is not a DOI. It starts with "10.", for example 10.1000/xyz123.') : null],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'accessed' => ['nullable', 'date_format:Y-m-d'],
        ], ['year.regex' => 'Enter the year with four digits.']);

        return $this->page('publications::tools.citation', $request, [
            'values' => $values, 'result' => $validator->fails() ? null : (new Citation(['doi' => $doi] + $values))->all(),
        ], $validator->errors()->toArray());
    }

    /** @param  array<string, string|null>  $values */
    private function fromDoi(Request $request, PublicationRegistry $registry, array $values): Response
    {
        $typed = is_string($request->input('lookup')) ? mb_substr($request->input('lookup'), 0, 300) : '';
        $answer = fn (string $error) => $this->page('publications::tools.citation', $request, ['values' => $values, 'lookup' => $typed], ['lookup' => [$error]]);
        $doi = Doi::normalise($typed);
        if ($doi === null) {
            return $answer('This is not a DOI. It starts with "10.", for example 10.1000/xyz123.');
        }

        $visitor = 'tool-doi|'.ClientNetwork::key($request->ip());
        if (! RateLimiter::attempt($visitor, 10, fn () => true) || ! RateLimiter::attempt('tool-doi', self::LOOKUPS, fn () => true)) {
            return $answer('Too many lookups at the moment. Try again in a minute, or type the details below.');
        }
        try {
            $record = $registry->find($doi);
        } catch (RegistryUnavailable) {
            return $answer('The lookup is not available at the moment. Try again later, or type the details below.');
        }
        if ($record === null) {
            return $answer('Crossref and DataCite have no publication with this DOI. Check it, or type the details below.');
        }

        $type = $record['type'] === 'proceedings' ? 'book' : $record['type'];
        $values = [
            'type' => isset(Citation::TYPES[$type]) ? $type : 'other', 'title' => $record['title'], 'year' => $record['year'] === null ? null : (string) $record['year'],
            'authors' => implode("\n", array_map(fn (array $a) => $a['inverted'] ?? $a['name'], $record['authors'])),
            'container' => $record['container'], 'volume' => $record['volume'], 'issue' => $record['issue'], 'pages' => $record['pages'], 'publisher' => $record['publisher'], 'doi' => $record['doi'],
        ] + $values;

        return $this->page('publications::tools.citation', $request, [
            'values' => $values, 'lookup' => $typed, 'result' => (new Citation($values))->all(),
            'source' => $record['source'], 'retracted' => $record['is_retracted'], 'editors' => $record['role'] === 'editor' && $record['authors'] !== [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, string>>  $errors
     */
    private function page(string $view, Request $request, array $data, array $errors = []): Response
    {
        // Shared, because the form fields are components and do not see this page's own data.
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

        return response()->view($view, $data, $errors === [] ? 200 : 422)
            ->withHeaders($request->isMethod('post') ? ['Cache-Control' => 'no-store, private'] : []);
    }
}
