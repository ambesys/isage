<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Platform\Http\Controllers\BlogController;
use Modules\Platform\Models\Post;
use Modules\Platform\Pages\PageRenderer;
use Modules\Platform\Services\Audit;

class BlogPostsController
{
    public function __construct(private readonly PageRenderer $renderer, private readonly Audit $audit) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Blog/Index', [
            'posts' => Post::query()->newest()->get()->map(fn (Post $p) => [
                'id' => $p->id, 'title' => $p->title, 'day' => $p->happened_on->isoFormat('D MMMM YYYY'), 'published' => $p->published_at !== null, 'url' => route('blog.show', $p->slug, false),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Blog/Edit', ['post' => null, 'today' => now()->toDateString()]);
    }

    public function edit(Post $post): Response
    {
        return Inertia::render('Admin/Blog/Edit', [
            'today' => now()->toDateString(),
            'post' => [...$post->only('id', 'title', 'summary', 'body'), 'happened_on' => $post->happened_on->toDateString(), 'published' => $post->published_at !== null, 'url' => route('blog.show', $post->slug, false)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $post = $this->save($request, new Post);

        return redirect()->route('admin.blog.edit', $post)->with('success', $post->published_at ? 'The post is published.' : 'Draft saved.');
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->save($request, $post);

        return back()->with('success', $post->published_at ? 'Saved. Visitors see the new text.' : 'Draft saved. Visitors do not see it.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $this->audit->record('blog.deleted', $post, ['title' => $post->title]);
        $post->delete();

        return redirect()->route('admin.blog.index')->with('success', 'The post was deleted.');
    }

    public function preview(Post $post, BlogController $blog): View
    {
        return $blog->render($post, true);
    }

    private function save(Request $request, Post $post): Post
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:60000'],
            'happened_on' => ['required', 'date_format:Y-m-d', 'after:2026-12-01', 'before_or_equal:tomorrow'],
            'published' => ['required', 'boolean'],
        ], [], ['happened_on' => 'date', 'body' => 'text']);
        $data['body'] = trim(str_replace("\r\n", "\n", $data['body']));
        if ($problems = $this->renderer->problems($data['body'])) {
            throw ValidationException::withMessages(['body' => $problems]);
        }

        // The address stays once the post has been public, so that links keep working.
        if (! $post->exists) {
            $post->slug = $this->slug($data['title']);
        }
        $post->fill(['title' => $data['title'], 'summary' => $data['summary'], 'body' => $data['body'], 'happened_on' => $data['happened_on'], 'published_at' => $data['published'] ? ($post->published_at ?? now()) : null])->save();
        $this->audit->record('blog.saved', $post, ['published' => $data['published']]);

        return $post;
    }

    private function slug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 100, '') ?: 'post';
        for ($slug = $base, $n = 2; Post::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
