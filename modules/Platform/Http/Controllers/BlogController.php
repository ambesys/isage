<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Modules\Platform\Models\Post;
use Modules\Platform\Pages\PageRenderer;

class BlogController
{
    public function __construct(private readonly PageRenderer $renderer) {}

    public function index(): View
    {
        return view('platform::blog.index', ['posts' => Post::query()->published()->newest()->paginate(12)]);
    }

    public function show(string $slug): View
    {
        return $this->render(Post::query()->published()->where('slug', $slug)->firstOrFail());
    }

    /** Also used by staff to look at a draft. */
    public function render(Post $post, bool $preview = false): View
    {
        return view('platform::blog.show', [
            'post' => $post, 'preview' => $preview, 'html' => $this->renderer->html($post->body),
            'others' => Post::query()->published()->newest()->whereKeyNot($post->id)->limit(4)->get(),
        ]);
    }
}
