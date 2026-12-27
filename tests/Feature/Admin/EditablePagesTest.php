<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Models\PageVersion;
use Modules\Platform\Pages\PageCatalog;
use Modules\Platform\Pages\PageRenderer;
use Modules\Platform\Pages\PageTexts;

beforeEach(function () {
    $this->staff = staff('super_admin');
    $this->draft = fn (string $page, array $content, int $revision = 0, array $extra = []) => $this->actingAs($this->staff)
        ->from("/admin/pages/{$page}")->put("/admin/pages/{$page}", [...PageCatalog::builtIn($page), ...$content, 'revision' => $revision, ...$extra]);
    $this->publish = fn (string $page, int $revision = 1) => $this->actingAs($this->staff)->from("/admin/pages/{$page}")->post("/admin/pages/{$page}/publish", ['revision' => $revision]);
});

test('a draft is only for staff until it is published', function () {
    ($this->draft)('about', ['body' => "## Our aim\n\nWelcome to {brand}.", 'facts' => "One **fact**\nTwo"])->assertSessionHasNoErrors();
    $this->get('/admin/pages/about/preview')->assertOk()->assertSee('Welcome to '.brand('name'))->assertSee('this draft is not published');
    $this->get('/about')->assertDontSee('Our aim')->assertSee('What we do');

    ($this->publish)('about')->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/about')->assertOk()->assertSee('<h2 id="our-aim">Our aim</h2>', false)->assertSee('<li>One <strong>fact</strong></li>', false)->assertDontSee('What we do')->assertDontSee('Preview for staff');
    $this->get('/admin/pages/about/preview')->assertRedirect('/login');
    expect(DB::table('audit_logs')->where('action', 'page.published')->count())->toBe(1);
});

test('only staff who manage settings can edit pages', function () {
    foreach ([[member(), 404], [staff('content_moderator'), 403]] as [$user, $status]) {
        $this->actingAs($user)->get('/admin/pages')->assertStatus($status);
        $this->actingAs($user)->put('/admin/pages/about', ['body' => 'x', 'revision' => 0])->assertStatus($status);
        $this->actingAs($user)->get('/admin/pages/about/preview')->assertStatus($status);
    }
    $this->actingAs($this->staff)->get('/admin/pages/credits')->assertNotFound();
    expect(PageVersion::query()->count())->toBe(0);
});

test('unsafe or unknown text is refused', function (string $text, string $reason) {
    ($this->draft)('about', ['body' => $text])->assertInvalid(['body' => $reason]);
    expect(PageVersion::query()->count())->toBe(0);
})->with([
    'script' => ["Hi\n\n<script>alert(1)</script>", 'HTML is not allowed'],
    'inline HTML' => ['Hi <b onclick="x()">you</b>', 'HTML is not allowed'],
    'picture' => ['![x](https://example.org/x.png)', 'Pictures cannot'],
    'script link' => ['[x](javascript:alert(1))', 'is not allowed'],
    'link without https' => ['[x](http://example.org)', 'is not allowed'],
    'link to another host' => ['[x](//example.org/a)', 'is not allowed'],
    'page title' => ['# Big', 'Headings start with'],
    'unknown placeholder' => ['Hi {password}', '{password} is not a placeholder'],
    'picture inside a sentence' => ['See {photo} here', 'on a line of its own'],
]);

test('text that skipped the check is still made safe when it is shown', function () {
    $html = app(PageRenderer::class)->html("<script>alert(1)</script>\n\n[a](javascript:alert(1)) ![b](https://example.org/x.png) [c](//example.org) <img src=x onerror=y>");
    expect($html)->not->toContain('<script')->not->toContain('<img')->not->toContain('href')->not->toContain('javascript:');
});

test('a setting used as a placeholder can never become formatting', function () {
    settings()->set(['brand.name' => '**X** <i>y</i> [z](https://example.org)']);
    expect(app(PageRenderer::class)->html('Hi {brand}'))->toContain('Hi **X** &lt;i&gt;y&lt;/i&gt; [z](https://example.org)')->not->toContain('<strong>');
});

test('required text cannot be removed', function (string $page, string $placeholder) {
    ($this->draft)($page, ['body' => 'Short text.'])->assertInvalid(['body' => "must contain {{$placeholder}}"]);
})->with([['membership', 'disclaimer'], ['terms', 'disclaimer'], ['privacy', 'contact_email'], ['privacy', 'ai_training']]);

test('two people cannot overwrite each other', function () {
    ($this->draft)('about', ['body' => 'First'])->assertSessionHasNoErrors();
    ($this->draft)('about', ['body' => 'Second, from an old window'], 0)->assertSessionHasErrors('revision');
    ($this->publish)('about', 5)->assertSessionHasErrors('revision');
    ($this->draft)('about', ['body' => 'Second'], 1)->assertSessionHasNoErrors();
    expect(app(PageTexts::class)->draft('about'))->content->toMatchArray(['body' => 'Second'])->revision->toBe(2);
    expect(PageVersion::query()->count())->toBe(1);
});

test('new terms get their own version, and consents point to it', function () {
    $texts = app(PageTexts::class);
    expect($texts->policyVersion('terms'))->toBe(config('platform.policy_versions.terms'));

    $this->travelTo('2027-02-03 10:00');
    ($this->draft)('terms', ['body' => "New terms.\n\n{disclaimer}"], 0, ['legal_draft' => false]);
    ($this->publish)('terms');
    expect($texts->policyVersion('terms'))->toBe('2027-02-03-v1')->and($texts->policyVersion('privacy'))->toBe(config('platform.policy_versions.privacy'));
    auth()->logout();
    $this->get('/terms')->assertSee('Version 2027-02-03-v1')->assertDontSee('Draft pending legal review');
    $this->get('/privacy')->assertSee('Draft pending legal review');

    $this->post('/register', [
        'given_name' => 'Ada', 'family_name' => 'Test', 'email' => 'ada.new@example.org', 'password' => 'a-Long-passphrase-42', 'password_confirmation' => 'a-Long-passphrase-42',
        'country_code' => 'IN', 'roles' => ['professor'], 'primary_role' => 'professor', 'age_confirmed' => '1', 'terms' => '1',
    ])->assertSessionHasNoErrors();
    expect(UserConsent::query()->where('user_id', User::query()->where('email', 'ada.new@example.org')->value('id'))->pluck('document_version', 'consent_type'))
        ->toMatchArray(['terms' => '2027-02-03-v1', 'privacy' => config('platform.policy_versions.privacy')]);
});

test('history can be viewed and brought back as a draft', function () {
    foreach (['One', 'Two'] as $text) {
        ($this->draft)('about', ['body' => $text], 0, ['note' => "Note {$text}"]);
        ($this->publish)('about');
    }
    $this->get('/admin/pages/about')->assertInertia(fn (AssertableInertia $p) => $p->where('history.0.version', 2)->where('history.1.note', 'Note One')->where('draft', null)->where('content.body', 'Two'));
    $this->get('/admin/pages/about/preview?version=1')->assertSee('One');
    $this->get('/admin/pages/about/preview')->assertNotFound();

    $this->post('/admin/pages/about/restore/1')->assertSessionHasNoErrors();
    $this->get('/about')->assertSee('Two');
    ($this->publish)('about');
    $this->get('/about')->assertSee('One');

    $this->post('/admin/pages/about/restore/0');
    expect(app(PageTexts::class)->draft('about')->content)->toEqual(PageCatalog::builtIn('about'));
    $this->delete('/admin/pages/about')->assertSessionHasNoErrors();
    expect(app(PageTexts::class)->draft('about'))->toBeNull()->and(PageVersion::query()->where('page', 'about')->max('version'))->toBe(3);
});

test('the home page has short plain texts, and its disclaimer stays', function () {
    ($this->draft)('home', ['hero_label' => 'Free for {brand} <b>members</b>', 'never' => "First\n\nSecond"])->assertSessionHasNoErrors();
    ($this->publish)('home');
    $this->get('/')->assertSee('Free for '.brand('name').' <b>members</b>')->assertSee('• Second')->assertSee('does not certify academic qualifications');
    ($this->draft)('home', ['join_text' => '{disclaimer}'])->assertSessionHasErrors('join_text');
});

test('every built-in text passes the rules for editors', function () {
    foreach (array_keys(PageCatalog::PAGES) as $page) {
        ($this->draft)($page, [])->assertSessionHasNoErrors();
        $this->get("/admin/pages/{$page}")->assertOk();
        $this->get("/admin/pages/{$page}/preview")->assertOk();
    }
});

test('a closed list stays in the text without a link', function () {
    $this->get('/privacy')->assertSee(url('/researchers').'"', false);
    settings()->set(['directories.researchers' => false]);
    $this->get('/privacy')->assertSee('researchers')->assertDontSee('href="'.url('/researchers').'"', false);
});
