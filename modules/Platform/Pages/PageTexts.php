<?php

namespace Modules\Platform\Pages;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Models\PageVersion;
use Modules\Platform\Services\Audit;

/** Drafts, published versions and history of the editable pages. */
class PageTexts
{
    public function __construct(private Audit $audit, private PageRenderer $renderer) {}

    public function live(string $page): ?PageVersion
    {
        return PageVersion::query()->where('page', $page)->where('version', '>', 0)->orderByDesc('version')->first();
    }

    public function draft(string $page): ?PageVersion
    {
        return PageVersion::query()->where('page', $page)->where('version', 0)->first();
    }

    /** @return array<string, string> what visitors see: the last published text, or the built-in one */
    public function content(string $page, ?PageVersion $version = null): array
    {
        $builtIn = PageCatalog::builtIn($page);
        $version ??= $this->live($page);

        // Only known fields, so a field added later starts with its built-in text.
        return $version ? array_merge($builtIn, array_intersect_key($version->content, $builtIn)) : $builtIn;
    }

    /** @param array<string, string> $content */
    public function save(string $page, array $content, bool $legalDraft, ?string $note, int $revision, int $staffId): PageVersion
    {
        $this->check($page, $content);

        return DB::transaction(function () use ($page, $content, $legalDraft, $note, $revision, $staffId): PageVersion {
            $draft = PageVersion::query()->where('page', $page)->where('version', 0)->lockForUpdate()->first();
            if (($draft->revision ?? 0) !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Somebody else changed this draft while you were editing. Copy your text, reload the page and add it again.']);
            }
            $draft ??= new PageVersion(['page' => $page, 'version' => 0]);
            $draft->fill(['content' => $content, 'legal_draft' => $legalDraft, 'note' => $note, 'revision' => $revision + 1, 'edited_by' => $staffId])->save();

            return $draft;
        });
    }

    public function publish(string $page, int $revision, int $staffId): PageVersion
    {
        return DB::transaction(function () use ($page, $revision, $staffId): PageVersion {
            $draft = PageVersion::query()->where('page', $page)->where('version', 0)->lockForUpdate()->first();
            if (! $draft || $draft->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'This draft was changed or published in the meantime. Reload the page.']);
            }
            // The rules may have changed since the draft was saved.
            $this->check($page, $draft->content);
            $draft->update([
                'version' => 1 + (int) PageVersion::query()->where('page', $page)->max('version'),
                'published_at' => now(),
                'edited_by' => $staffId,
            ]);
            $this->audit->record('page.published', $draft, ['page' => $page, 'version' => $draft->version], $staffId);

            return $draft;
        });
    }

    public function discard(string $page, int $staffId): void
    {
        if ($draft = $this->draft($page)) {
            $draft->delete();
            $this->audit->record('page.draft_discarded', null, ['page' => $page], $staffId);
        }
    }

    /** Copies an earlier version, or the built-in text (0), into the draft. Nothing changes for visitors yet. */
    public function restore(string $page, int $version, int $staffId): PageVersion
    {
        $old = $version === 0 ? null : PageVersion::query()->where('page', $page)->where('version', $version)->firstOrFail();

        return $this->save(
            $page,
            $old ? $this->content($page, $old) : PageCatalog::builtIn($page),
            $old ? $old->legal_draft : PageCatalog::PAGES[$page]['legal'] ?? false,
            $old ? "Copy of version {$version}" : 'Copy of the built-in text',
            $this->draft($page)->revision ?? 0,
            $staffId,
        );
    }

    /** The document version stored with a member's consent. */
    public function policyVersion(string $policy): ?string
    {
        return $this->live($policy)?->label() ?? PageCatalog::PAGES[$policy]['version'][0] ?? null;
    }

    /** @param array<string, string> $content */
    private function check(string $page, array $content): void
    {
        $errors = [];
        foreach ($content as $field => $text) {
            if ($page === 'home') {
                preg_match_all('/\{([^{}\n]*)\}/', $text, $found);
                foreach (array_diff($found[1], ['brand', 'id_label']) as $name) {
                    $errors[$field][] = "{{$name}} cannot be used on the home page.";
                }
            } elseif ($problems = $this->renderer->problems($text)) {
                $errors[$field] = $problems;
            }
        }
        foreach (PageCatalog::PAGES[$page]['required'] ?? [] as $name) {
            if (! str_contains($content['body'] ?? '', "{{$name}}")) {
                $errors['body'][] = "This page must contain {{$name}}: ".lcfirst(PageCatalog::PLACEHOLDERS[$name]).'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
