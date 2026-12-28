<?php

use Illuminate\Support\Facades\Http;
use Modules\Publications\Models\Publication;
use Modules\Publications\Tools\Citation;
use Modules\Publications\Tools\HIndex;

/** @return array<string, string> all formats, by the first word of their name */
function cite(array $data): array
{
    $all = (new Citation($data + ['type' => 'journal_article']))->all();

    return collect($all['styles'] + $all['files'])->mapWithKeys(fn ($text, $name) => [strtok($name, ' ') => $text])->all();
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->article = ['title' => 'On testing', 'authors' => "Example, Ada Jean-Marie\nSample, Ben", 'year' => '2024', 'container' => 'Journal of Testing', 'volume' => '9', 'issue' => '12', 'pages' => '1-9', 'publisher' => 'Test Press', 'doi' => '10.5555/test.123'];
    $this->work = fn (array $changes = []) => Http::fake(['api.crossref.org/*' => Http::response(['message' => $changes + [
        'DOI' => '10.5555/TEST.123', 'type' => 'journal-article', 'title' => ['On <i>testing</i>'], 'container-title' => ['Journal of Testing'], 'publisher' => 'Test Press',
        'volume' => '9', 'issue' => '12', 'page' => '1-9', 'issued' => ['date-parts' => [[2024]]],
        'author' => [['given' => 'Ludwig', 'family' => 'van Example'], ['name' => 'Testing Group']],
    ]])]);
});

it('works out the h-index', function (array $citations, int $h, int $i10) {
    expect(HIndex::of($citations))->toMatchArray(['h' => $h, 'i10' => $i10, 'works' => count($citations), 'citations' => array_sum($citations)]);
})->with([
    [[25, 8, 5, 3, 3], 3, 1], [[3, 25, 3, 8, 5], 3, 1], [[10, 8, 5, 4, 3], 4, 1], [[0, 0], 0, 0], [[1], 1, 0], [[100], 1, 1], [[4, 4, 4, 4], 4, 0], [[5, 5, 5, 5, 5, 5], 5, 0],
]);

it('answers on the page and keeps nothing', function () {
    $this->post('/tools/h-index', ['citations' => "25, 8\n5;3 3"])->assertOk()->assertSee('h-index: 3')->assertSee('3 publications have at least 3 citations each.')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect(json_encode(session()->all()))->not->toContain('25, 8');
    $this->post('/tools/h-index', ['citations' => '0 0'])->assertSee('h-index: 0');
});

it('explains what is wrong with the numbers', function (mixed $input, string $message) {
    $this->post('/tools/h-index', ['citations' => $input])->assertStatus(422)->assertSee($message)->assertDontSee('id="result"', false);
    expect(session()->all())->not->toHaveKeys(['errors', '_old_input']);
})->with([['', 'at least one'], ['12, many', 'whole numbers only'], ['-4', 'whole numbers only'], ['3.5', 'whole numbers only'], ['123456789', 'too large'], [str_repeat('1 ', 5001), 'more than 5,000'], [['a'], 'at least one']]);

it('writes a journal article in every style', function () {
    expect(cite($this->article))->toBe([
        'APA' => 'Example, A. J.-M., &amp; Sample, B. (2024). On testing. <i>Journal of Testing</i>, <i>9</i>(12), 1–9. https://doi.org/10.5555/test.123',
        'MLA' => 'Example, Ada Jean-Marie, and Ben Sample. “On testing.” <i>Journal of Testing</i>, vol. 9, no. 12, 2024, pp. 1–9, https://doi.org/10.5555/test.123.',
        'Vancouver' => 'Example AJM, Sample B. On testing. Journal of Testing. 2024;9(12):1–9. doi:10.5555/test.123',
        'BibTeX' => "@article{example2024,\n  author = {Example, Ada Jean-Marie and Sample, Ben},\n  title = {{On testing}},\n  journal = {Journal of Testing},\n  year = {2024},\n  volume = {9},\n  number = {12},\n  pages = {1--9},\n  publisher = {Test Press},\n  doi = {10.5555/test.123}\n}",
        'RIS' => "TY  - JOUR\nAU  - Example, Ada Jean-Marie\nAU  - Sample, Ben\nTI  - On testing\nT2  - Journal of Testing\nPY  - 2024\nVL  - 9\nIS  - 12\nSP  - 1\nEP  - 9\nPB  - Test Press\nDO  - 10.5555/test.123\nUR  - https://doi.org/10.5555/test.123\nER  - ",
    ]);
});

it('writes other kinds of work', function (array $data, string $apa, string $mla, string $vancouver) {
    $all = cite($data);
    expect([$all['APA'], $all['MLA'], $all['Vancouver']])->toBe([$apa, $mla, $vancouver]);
})->with([
    'book' => [['type' => 'book', 'title' => 'Why test?', 'authors' => 'Example, Ada', 'year' => '2020', 'publisher' => 'Test Press'],
        'Example, A. (2020). <i>Why test?</i> Test Press.', 'Example, Ada. <i>Why test?</i> Test Press, 2020.', 'Example A. Why test? Test Press; 2020.'],
    'chapter' => [['type' => 'book_chapter', 'title' => 'Basics', 'authors' => 'Example, Ada', 'year' => '2020', 'container' => 'Handbook of tests', 'pages' => '5-20', 'publisher' => 'Test Press'],
        'Example, A. (2020). Basics. In <i>Handbook of tests</i> (pp. 5–20). Test Press.', 'Example, Ada. “Basics.” <i>Handbook of tests</i>, Test Press, 2020, pp. 5–20.', 'Example A. Basics. In: Handbook of tests. Test Press; 2020. p. 5–20.'],
    'dataset' => [['type' => 'dataset', 'title' => 'Test results', 'authors' => 'Testing Group', 'year' => '2021', 'publisher' => 'Data Archive', 'doi' => '10.5555/data'],
        'Testing Group. (2021). <i>Test results</i> [Data set]. Data Archive. https://doi.org/10.5555/data', 'Testing Group. <i>Test results</i>. Data Archive, 2021, https://doi.org/10.5555/data.', 'Testing Group. Test results. Data Archive; 2021. doi:10.5555/data'],
    'thesis' => [['type' => 'thesis', 'title' => 'A long study', 'authors' => 'Example, Ada', 'year' => '2019', 'publisher' => 'Example University'],
        'Example, A. (2019). <i>A long study</i> [Thesis, Example University].', 'Example, Ada. <i>A long study</i>. Example University, 2019.', 'Example A. A long study. Example University; 2019.'],
    'web page without author or date' => [['type' => 'web_page', 'title' => 'How to test', 'container' => 'Test Site', 'url' => 'https://example.org/a?b=1&c=2', 'accessed' => '2026-12-01'],
        '<i>How to test</i>. (n.d.). Test Site. https://example.org/a?b=1&amp;c=2', '“How to test.” <i>Test Site</i>, https://example.org/a?b=1&amp;c=2. Accessed 1 Dec 2026.', 'How to test [Internet]. Test Site. [cited 2026 Dec 1]. Available from: https://example.org/a?b=1&amp;c=2'],
    'article number' => [['title' => 'Short', 'authors' => 'Example, Ada', 'year' => '2022', 'container' => 'Test Letters', 'volume' => '3', 'pages' => 'e0123'],
        'Example, A. (2022). Short. <i>Test Letters</i>, <i>3</i>, Article e0123.', 'Example, Ada. “Short.” <i>Test Letters</i>, vol. 3, 2022, p. e0123.', 'Example A. Short. Test Letters. 2022;3:e0123.'],
]);

it('shortens long author lists the way each style asks for', function () {
    $list = fn (int $n) => cite(['authors' => implode("\n", array_map(fn ($i) => "Name{$i}, Ada", range(1, $n)))] + $this->article);

    expect($list(3)['APA'])->toStartWith('Name1, A., Name2, A., &amp; Name3, A. (2024)')->and($list(3)['MLA'])->toStartWith('Name1, Ada, et al. “On')
        ->and($list(6)['Vancouver'])->toStartWith('Name1 A, Name2 A, Name3 A, Name4 A, Name5 A, Name6 A. On')->and($list(7)['Vancouver'])->toContain('Name6 A, et al. On')->not->toContain('Name7')
        ->and($list(20)['APA'])->toContain('Name19, A., &amp; Name20, A.')->and($list(25)['APA'])->toContain('Name19, A., … Name25, A. (2024)')->not->toContain('Name20,');
});

it('cannot be used to smuggle in markup, commands or extra lines', function () {
    $all = cite(['title' => "<script>alert(1)</script> 50% & \\input{x}\nER  - ", 'authors' => 'O\'Example & Co', 'container' => '<b>X</b>'] + $this->article);

    expect($all['APA'].$all['MLA'].$all['Vancouver'])->not->toContain('<script')->not->toContain('<b>')
        ->and($all['BibTeX'])->toContain('50\% \& \textbackslash{}input\{x\}')
        ->and(substr_count($all['RIS'], "\nER  - "))->toBe(1);
    $this->post('/tools/citation', ['type' => 'book', 'title' => '</pre><script>x</script>'])->assertOk()->assertDontSee('<script>x', false);
});

it('looks up a DOI, shows the citation and fills in the form', function () {
    ($this->work)();
    $this->post('/tools/citation', ['lookup' => 'https://doi.org/10.5555/TEST.123'])->assertOk()
        ->assertSee('van Example, L., &amp; Testing Group. (2024). On testing. <i>Journal of Testing</i>', false)->assertSee("van Example, Ludwig\nTesting Group</textarea>", false)
        ->assertSee('Details from Crossref.')->assertDontSee('was retracted');
    expect(Publication::query()->count())->toBe(0)->and(session()->all())->not->toHaveKey('_old_input');
});

it('says when a publication was retracted or has editors only', function () {
    ($this->work)(['updated-by' => [['type' => 'retraction']], 'author' => [], 'editor' => [['given' => 'Ed', 'family' => 'Itor']]]);
    $this->post('/tools/citation', ['lookup' => '10.5555/test.123'])->assertSee('This publication was retracted')->assertSee('lists editors here, not authors');
});

it('still lets people type the details when the lookup does not work', function (string $doi, int $status, string $message) {
    Http::fake(['*' => Http::response('', $status)]);
    $this->post('/tools/citation', ['lookup' => $doi])->assertStatus(422)->assertSee($message)->assertSee('Type the details');
})->with([
    ['hello', 200, 'This is not a DOI'],
    ['10.5555/none', 404, 'have no publication with this DOI'],
    ['10.5555/down', 503, 'not available at the moment'],
]);

it('limits lookups, but not typing', function () {
    ($this->work)();
    foreach (range(1, 10) as $i) {
        $this->post('/tools/citation', ['lookup' => '10.5555/test.123'])->assertOk();
    }
    $this->post('/tools/citation', ['lookup' => '10.5555/test.123'])->assertStatus(422)->assertSee('Too many lookups');
    $this->post('/tools/citation', $this->article + ['type' => 'journal_article'])->assertOk()->assertSee('Your reference');
});

it('checks the typed details', function (array $changes, string $message) {
    $this->post('/tools/citation', $changes + $this->article + ['type' => 'journal_article'])->assertStatus(422)->assertSee($message)->assertDontSee('Your reference')->assertSee('Example, Ada');
})->with([[['title' => ''], 'title field is required'], [['year' => '24'], 'four digits'], [['doi' => 'abc'], 'This is not a DOI'], [['url' => 'javascript:alert(1)'], 'url'], [['type' => 'poem'], 'type'], [['accessed' => 'soon'], 'accessed']]);

it('is linked from the footer', function () {
    $this->get('/')->assertSee('href="'.route('tools').'"', false);
});
