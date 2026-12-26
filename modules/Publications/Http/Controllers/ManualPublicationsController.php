<?php

namespace Modules\Publications\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Support\Doi;
use Modules\Publications\Actions\ManualPublications;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/** The form for publications without a DOI. */
class ManualPublicationsController
{
    private const FIELDS = ['type', 'title', 'role', 'container', 'publisher', 'year', 'volume', 'issue', 'pages', 'url'];

    public function create(Request $request): Response
    {
        return $this->form(['authors' => [$request->user()->name], 'author' => 0], null);
    }

    public function store(Request $request, ManualPublications $manual): RedirectResponse
    {
        $manual->add($request->user(), $this->validated($request));

        return redirect()->route('app.publications.index')->with('success', 'Publication added to your profile.');
    }

    public function edit(Request $request, PublicationClaim $claim): Response
    {
        $publication = $this->own($request, $claim);
        abort_if($claim->status === 'confirmed', 404);

        return $this->form($publication->only(self::FIELDS) + ['authors' => $publication->authors()->pluck('name')->all(), 'author' => $claim->author->position], $claim->ulid);
    }

    public function update(Request $request, PublicationClaim $claim, ManualPublications $manual): RedirectResponse
    {
        $this->own($request, $claim);
        $manual->change($request->user(), $claim, $this->validated($request));

        return redirect()->route('app.publications.index')->with('success', 'Saved.');
    }

    /** @param array<string, mixed> $values */
    private function form(array $values, ?string $ulid): Response
    {
        return Inertia::render('App/Publications/Manual', ['ulid' => $ulid, 'values' => $values, 'types' => Publication::TYPES]);
    }

    private function own(Request $request, PublicationClaim $claim): Publication
    {
        abort_unless($claim->user_id === $request->user()->id && $claim->publication->isTyped(), 404);

        return $claim->publication;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $noDoi = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && Doi::normalise($value) !== null) {
                $fail('This is a DOI. Go back and add the publication by its DOI, so the details come from the registry.');
            }
        };

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Publication::TYPES))],
            'title' => ['required', 'string', 'max:1000', $noDoi],
            'role' => ['required', Rule::in(['author', 'editor'])],
            'authors' => ['required', 'array', 'list', 'max:100'],
            'authors.*' => ['required', 'string', 'max:300', 'distinct'],
            'author' => ['required', 'integer', 'min:0', fn (string $a, mixed $value, Closure $fail) => isset($request->array('authors')[(int) $value]) || $fail('Choose which name is yours.')],
            'container' => ['nullable', 'string', 'max:500'],
            'publisher' => ['nullable', 'string', 'max:300'],
            'year' => ['required', 'integer', 'min:1500', 'max:'.(now()->year + 1)],
            'volume' => ['nullable', 'string', 'max:50'],
            'issue' => ['nullable', 'string', 'max:50'],
            'pages' => ['nullable', 'string', 'max:50'],
            'url' => ['nullable', 'url:http,https', 'max:500', $noDoi],
        ], ['author.required' => 'Choose which name is yours.', 'authors.required' => 'Write at least your own name.', 'authors.*.distinct' => 'Two names are the same.']);

        return ['author' => (int) $data['author'], 'year' => (int) $data['year']] + $data;
    }
}
