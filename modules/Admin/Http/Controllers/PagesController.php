<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Platform\Http\Controllers\HomeController;
use Modules\Platform\Http\Controllers\PageController;
use Modules\Platform\Models\PageVersion;
use Modules\Platform\Pages\PageCatalog;
use Modules\Platform\Pages\PageTexts;

/** Editing the public pages: draft, preview, publish and history. */
class PagesController
{
    public function __construct(private PageTexts $texts) {}

    public function index(): Response
    {
        $versions = PageVersion::query()->orderBy('version')->get()->groupBy('page');

        return Inertia::render('Admin/Pages/Index', [
            'pages' => collect(PageCatalog::PAGES)->map(function (array $page, string $slug) use ($versions): array {
                $live = $versions->get($slug)?->where('version', '>', 0)->last();

                return [
                    'slug' => $slug,
                    'title' => $page['title'],
                    'url' => $slug === 'home' ? '/' : "/{$slug}",
                    'live' => $live ? "Version {$live->version}, published ".$live->published_at?->isoFormat('D MMMM YYYY') : 'Built-in text',
                    'has_draft' => (bool) $versions->get($slug)?->contains('version', 0),
                ];
            })->values(),
        ]);
    }

    public function edit(string $page): Response
    {
        $draft = $this->texts->draft($page);
        $live = $this->texts->live($page);
        $history = PageVersion::query()->where('page', $page)->where('version', '>', 0)->orderByDesc('version')->get();
        $names = User::query()->whereIn('id', $history->pluck('edited_by')->filter())->pluck('name', 'id');
        $about = PageCatalog::PAGES[$page];

        return Inertia::render('Admin/Pages/Edit', [
            'slug' => $page,
            'title' => $about['title'],
            'url' => $page === 'home' ? '/' : "/{$page}",
            'fields' => $page === 'home'
                ? collect(PageCatalog::HOME)->map(fn (array $f, string $key) => ['key' => $key, 'label' => $f[0], 'max' => $f[1], 'long' => $f[1] > 100])->values()
                : [
                    ['key' => 'facts', 'label' => 'Key facts beside the text (one per line, optional)', 'max' => 1500, 'long' => true, 'rows' => 4],
                    ['key' => 'body', 'label' => 'Text', 'max' => 60000, 'long' => true, 'rows' => 26],
                ],
            'content' => $this->texts->content($page, $draft ?? $live),
            'draft' => $draft ? ['revision' => $draft->revision, 'saved' => $draft->updated_at?->diffForHumans()] : null,
            'note' => $draft?->note,
            'legal' => $about['legal'] ?? false,
            'policy' => $about['policy'] ?? false,
            'legalDraft' => ($draft ?? $live)->legal_draft ?? ($about['legal'] ?? false),
            'required' => $about['required'] ?? [],
            'placeholders' => $page === 'home' ? array_intersect_key(PageCatalog::PLACEHOLDERS, ['brand' => 1, 'id_label' => 1]) : PageCatalog::PLACEHOLDERS,
            'blocks' => $page === 'home' ? [] : PageCatalog::BLOCKS,
            'history' => $history->map(fn (PageVersion $v) => [
                'version' => $v->version, 'note' => $v->note, 'by' => $names[$v->edited_by] ?? 'Former staff member', 'at' => $v->published_at?->isoFormat('D MMMM YYYY, HH:mm'),
            ]),
        ]);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        $limits = $page === 'home' ? array_map(fn (array $f) => $f[1], PageCatalog::HOME) : ['facts' => 1500, 'body' => 60000];
        $rules = ['revision' => ['required', 'integer', 'min:0'], 'legal_draft' => ['boolean'], 'note' => ['nullable', 'string', 'max:300']];
        foreach ($limits as $field => $max) {
            $rules[$field] = [$field === 'facts' ? 'nullable' : 'required', 'string', "max:{$max}"];
        }
        $data = $request->validate($rules, ['required' => 'This cannot be empty.']);

        $this->texts->save(
            $page,
            array_map(fn ($text) => trim(str_replace("\r\n", "\n", (string) $text)), array_intersect_key($data, $limits)),
            (bool) ($data['legal_draft'] ?? false),
            $data['note'] ?? null,
            (int) $data['revision'],
            (int) $request->user()?->getAuthIdentifier(),
        );

        return back()->with('success', 'Draft saved. Visitors still see the published text.');
    }

    public function publish(Request $request, string $page): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $version = $this->texts->publish($page, (int) $data['revision'], (int) $request->user()?->getAuthIdentifier());

        return back()->with('success', "Version {$version->version} is published.");
    }

    public function discard(Request $request, string $page): RedirectResponse
    {
        $this->texts->discard($page, (int) $request->user()?->getAuthIdentifier());

        return back()->with('success', 'The draft was deleted.');
    }

    public function restore(Request $request, string $page, int $version): RedirectResponse
    {
        $this->texts->restore($page, $version, (int) $request->user()?->getAuthIdentifier());

        return back()->with('success', 'The earlier text is now your draft. Check it, then publish it.');
    }

    /** Shows the draft, or one published version, exactly as visitors would see it. */
    public function preview(Request $request, string $page): View
    {
        $number = $request->integer('version');
        $version = $number > 0
            ? PageVersion::query()->where('page', $page)->where('version', $number)->firstOrFail()
            : $this->texts->draft($page) ?? abort(404);

        return $page === 'home'
            ? app(HomeController::class)->render($version)
            : app(PageController::class)->render($page, $version, $number > 0 ? "version {$number}" : 'this draft is not published');
    }
}
