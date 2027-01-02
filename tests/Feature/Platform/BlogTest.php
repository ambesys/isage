<?php

use Illuminate\Support\Facades\File;
use Modules\Platform\Models\Post;
use Modules\Platform\Pages\PageRenderer;

beforeEach(function () {
    $this->staff = staff('super_admin');
    $this->data = fn (array $with = []) => ['title' => 'A new tool', 'summary' => 'What it does.', 'body' => "## Use\n\nSee [contact](/contact).", 'happened_on' => now()->toDateString(), 'published' => true, ...$with];
});

it('shows published posts, newest day first, and keeps drafts for staff', function () {
    $this->actingAs($this->staff)->post('/admin/blog', ($this->data)())->assertSessionHasNoErrors();
    $this->post('/admin/blog', ($this->data)(['title' => 'Not ready', 'published' => false]))->assertSessionHasNoErrors();
    $draft = Post::query()->where('slug', 'not-ready')->sole();
    $this->get("/admin/blog/{$draft->id}/preview")->assertOk()->assertSee('Preview for staff')->assertSee('noindex', false);

    auth()->logout();
    $this->get('/blog')->assertOk()->assertSee('A new tool')->assertDontSee('Not ready');
    $this->get('/blog/a-new-tool')->assertOk()->assertSee('<h2>Use</h2>', false)->assertSee('"BlogPosting"', false)->assertDontSee('Written on');
    $this->get('/blog/not-ready')->assertNotFound();
    $this->get("/admin/blog/{$draft->id}/preview")->assertRedirect('/login');
});

it('says when a post was written later than its date', function () {
    $this->travelTo('2027-01-02 12:00');
    $this->artisan('blog:first-posts')->assertSuccessful();
    $this->get('/blog')->assertSeeInOrder(['1 January 2027', '30 December 2026', '28 December 2026']);
    $this->get('/blog/isage-is-open')->assertOk()->assertSee('28 December 2026')->assertSee('Written on 2 January 2027')->assertSee('"datePublished":"2027-01-02', false);

    Post::query()->where('slug', 'isage-is-open')->update(['title' => 'Edited']);
    $this->artisan('blog:first-posts')->assertSuccessful();
    expect(Post::query()->count())->toBe(3)->and(Post::query()->where('title', 'Edited')->exists())->toBeTrue();
});

it('has first posts that staff can save again as they are', function () {
    foreach (File::files(base_path('modules/Platform/resources/blog')) as $file) {
        [, $summary, $body] = explode("\n", $file->getContents(), 3);
        expect(app(PageRenderer::class)->problems($body))->toBe([])->and(mb_strlen($summary))->toBeLessThan(300);
    }
});

it('keeps the address after a new title, refuses HTML, and is for the right staff only', function () {
    $this->actingAs($this->staff)->post('/admin/blog', ($this->data)());
    $post = Post::query()->sole();
    $first = $post->published_at;
    $this->travel(1)->days();
    $this->put("/admin/blog/{$post->id}", ($this->data)(['title' => 'Another title']))->assertSessionHasNoErrors();
    expect($post->refresh()->slug)->toBe('a-new-tool')->and($post->published_at->equalTo($first))->toBeTrue();
    $this->put("/admin/blog/{$post->id}", ($this->data)(['body' => '<script>x</script>']))->assertSessionHasErrors('body');
    $this->get('/admin/blog')->assertOk();
    $this->get('/admin/blog/new')->assertOk();
    $this->get("/admin/blog/{$post->id}")->assertOk();

    $this->actingAs(staff('content_moderator'))->get('/admin/blog')->assertForbidden();
    $this->delete("/admin/blog/{$post->id}")->assertForbidden();
    $this->actingAs($this->staff)->delete("/admin/blog/{$post->id}")->assertRedirect('/admin/blog');
    expect(Post::query()->count())->toBe(0);
});
