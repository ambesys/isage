<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Integrations\Models\SubjectArea;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\Collaborations;
use Modules\Platform\Http\Support\DirectoryInput;
use Symfony\Component\Intl\Countries;

/** /collaborations and one page per request. Neither is offered to search engines. */
class CollaborationDirectoryController
{
    private const PER_PAGE = 20;

    public function __construct(private readonly Collaborations $collaborations) {}

    public function index(Request $request): View
    {
        $chosen = DirectoryInput::chosen($request, ['q', 'type', 'subject', 'mode', 'country']);
        $results = $this->collaborations->visibleTo($request->user())->with(['profile', 'subjects'])
            ->when($chosen['q'] ?? null, function (Builder $q, string $text): void {
                foreach (array_slice(preg_split('/\s+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $word) {
                    $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
                    $q->where(fn (Builder $q) => $q->whereRaw("title like ? escape '!'", [$like])->orWhereRaw("description like ? escape '!'", [$like])->orWhereRaw("expertise like ? escape '!'", [$like]));
                }
            })
            ->when($chosen['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($chosen['mode'] ?? null, fn (Builder $q, string $mode) => $q->where('mode', $mode))
            ->when($chosen['country'] ?? null, fn (Builder $q, string $country) => $q->where('country_code', $country))
            ->when($chosen['subject'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('subjects', fn (Builder $q) => $q->whereIn('subject_areas.id', $this->within($slug))))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, page: DirectoryInput::page($request))->withPath(route('collaborations.index'))->appends($chosen);

        $countries = $this->collaborations->visibleTo($request->user())->whereNotNull('country_code')->distinct()->pluck('country_code')
            ->filter(fn (string $code) => Countries::exists($code))->mapWithKeys(fn (string $code) => [$code => Countries::getName($code)])->sort()->all();

        return view('networking::collaborations', [
            'address' => route('collaborations.index'),
            'pageTitle' => DirectoryInput::title('Collaboration requests', [CollaborationRequest::TYPES[$chosen['type'] ?? ''] ?? null], $results->currentPage()),
            'results' => $results,
            'chosen' => $chosen,
            'options' => [
                'type' => ['label' => 'Looking for', 'any' => 'Anything', 'values' => CollaborationRequest::TYPES],
                'subject' => ['label' => 'Subject', 'any' => 'All subjects', 'values' => $this->subjects($chosen['subject'] ?? null)],
                'mode' => ['label' => 'How', 'any' => 'Any way', 'values' => CollaborationRequest::MODES],
                'country' => ['label' => 'Country', 'any' => 'All countries', 'values' => $countries],
            ],
        ]);
    }

    public function show(Request $request, string $ulid): View
    {
        $post = $this->collaborations->visibleTo($request->user())->with(['profile', 'subjects.parent.parent.parent'])->where('ulid', $ulid)->firstOrFail();

        return view('networking::collaboration', [
            'post' => $post,
            'mine' => $request->user()?->id === $post->user_id,
            'replied' => $request->user() !== null && CollaborationReply::query()->where('collaboration_request_id', $post->id)->where('user_id', $request->user()->id)->exists(),
        ]);
    }

    /** @return array<string, string> */
    private function subjects(?string $chosen): array
    {
        return SubjectArea::query()->where('level', SubjectArea::FIELD)->orWhere('slug', $chosen)->orderBy('name')->pluck('name', 'slug')->all();
    }

    /** @return array<int, int> the subject and everything below it */
    private function within(string $slug): array
    {
        $all = $level = SubjectArea::query()->where('slug', $slug)->pluck('id')->all();
        while ($level !== []) {
            $level = SubjectArea::query()->whereIn('parent_id', $level)->pluck('id')->all();
            $all = [...$all, ...$level];
        }

        return $all;
    }
}
