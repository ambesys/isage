<?php

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Services\ResumeReader;
use Modules\Profiles\Support\DocumentLines;

/** The layout of LinkedIn's "Save to PDF": a narrow column first, and font sizes that tell a company from a title. */
function linkedinPdf(): string
{
    return Pdf::loadHTML(<<<'HTML'
    <html><head><style>@page{margin:30px}body{font-family:Helvetica;font-size:10.5pt}.s{position:absolute;left:0;top:0;width:150pt}.m{position:absolute;left:170pt;top:0;width:360pt}h1{font-size:26pt;margin:0;font-weight:normal}h2{font-size:15.75pt;margin:12pt 0 4pt;font-weight:normal}h3{font-size:13pt;margin:8pt 0 3pt;font-weight:normal}.h{font-size:12pt}.t{font-size:11.5pt}p{margin:2pt 0}</style></head><body><div class=s><h3>Contact</h3><p>amina@example.org</p><p>www.linkedin.com/in/amina-okafor-<br>1a2b3c (LinkedIn)</p><h3>Top Skills</h3><p>Hydrology</p><p>Remote Sensing</p><h3>Languages</h3><p>English (Native or Bilingual)</p><h3>Certifications</h3><p>Data Carpentry Instructor</p></div><div class=m><h1>Amina Okafor</h1><p class=h>Senior Lecturer in Hydrology at University of Lagos | Water security</p><p class=h>Lagos, Lagos State, Nigeria</p><h2>Summary</h2><p>I study rivers and floods in West Africa. My group works with cities on early warning.</p><h2>Experience</h2><p class=h>University of Lagos</p><p>8 years 4 months</p><p class=t>Senior Lecturer</p><p>September 2022 - Present (4 years 4 months)</p><p>Lagos, Nigeria</p><p>I lead the hydrology group.</p><p class=t>Lecturer</p><p>September 2018 - August 2022 (4 years)</p><p>Taught four courses a year.</p><p class=h>Delft University of Technology</p><p class=t>Postdoctoral Researcher</p><p>January 2016 - July 2018 (2 years 7 months)</p><p>Delft, Netherlands</p><h2>Education</h2><p class=h>University of Leeds</p><p>Doctor of Philosophy - PhD, Hydrology &middot; (2011 - 2015)</p><p class=h>University of Ibadan</p><p>Bachelor of Science - BS, Civil Engineering &middot; (2006 - 2010)</p><p>Page 1 of 1</p></div></body></html>
    HTML)->output();
}

/** A PDF with these drawing commands. Every letter of its font is half as wide as the font size. */
function drawnPdf(string $commands, bool $widths = true): string
{
    $parts = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($commands)." >>\nstream\n".$commands."\nendstream",
        '<< /Type /Font /Subtype /TrueType /BaseFont /Arial /Encoding /WinAnsiEncoding'.($widths ? ' /FirstChar 32 /LastChar 126 /Widths ['.implode(' ', array_fill(0, 95, 500)).']' : '').' >>'];
    $pdf = "%PDF-1.4\n";
    $at = [];
    foreach ($parts as $n => $part) {
        $at[] = strlen($pdf);
        $pdf .= ($n + 1)." 0 obj\n".$part."\nendobj\n";
    }
    $start = strlen($pdf);

    return $pdf."xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn (int $o) => sprintf("%010d 00000 n \n", $o), $at))
        ."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF";
}

/** @param list<string> $paragraphs */
function wordFile(array $paragraphs): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'cv');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
        .implode('', array_map(fn (string $p) => '<w:p><w:r><w:t>'.str_replace("\t", '</w:t><w:tab/><w:t>', e($p)).'</w:t></w:r></w:p>', $paragraphs)).'</w:body></w:document>');
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

/** Runs the reader on plain lines and gives one short text per entry. */
function readResume(string $text): array
{
    $found = (new ResumeReader)->read(array_map(fn (string $line) => ['text' => $line, 'size' => 0.0], explode("\n", $text)));

    return array_map(function (array $item) {
        $d = $item['data'];
        $place = ($d['organization'] ?? $d['institution'] ?? [])['name'] ?? $d['awarding_body'] ?? $d['issuer'] ?? $d['value'] ?? '';

        return implode(' | ', [$item['section'], $d['position_title'] ?? $d['title'] ?? $d['degree_name'] ?? $d['name'] ?? $d['type'], $place, $d['start_date'] ?? $d['start_year'] ?? '', $d['end_date'] ?? $d['end_year'] ?? $d['year'] ?? '']);
    }, $found['items']);
}

beforeEach(function () {
    $this->user = member([], ['headline' => null, 'bio' => null, 'country_code' => null, 'city' => null]);
    $this->upload = fn (string $bytes, string $name = 'cv.pdf'): TestResponse => $this->actingAs($this->user)
        ->post('/app/profile/import', ['file' => UploadedFile::fake()->createWithContent($name, $bytes)]);
});

it('puts a space only where the file shows a gap', function (string $commands, string $text, bool $widths = true) {
    expect(implode("\n", array_column(DocumentLines::pdf(drawnPdf($commands, $widths)), 'text')))->toBe($text);
})->with([
    'a word cut in two' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (My wri) Tj 1 0 0 1 80 700 Tm (ting) Tj ET', 'My writing'],
    'two words placed apart' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (My) Tj 1 0 0 1 63 700 Tm (writing) Tj ET', 'My writing'],
    'a hyphen on its own' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (hands) Tj 25 0 Td (-) Tj 5 0 Td (on) Tj ET', 'hands-on'],
    'pieces that follow each other' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (A) Tj (I-assisted ) Tj (work) Tj ET', 'AI-assisted work'],
    'letters moved a little' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm [(W) 80 (A) -90 (VE ) 20 (T) 110 (able)] TJ ET', 'WAVE Table'],
    'spaces drawn as gaps' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm [(My) -250 (wri) -28 (ting)] TJ ET', 'My writing'],
    'a gap at the end of a piece' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm [(My) -250 ()] TJ (writing) Tj ET', 'My writing'],
    'wider letter spacing' => ['BT /F1 10 Tf 2 Tc 1 0 0 1 50 700 Tm (Edu) Tj 1 0 0 1 71 700 Tm (cation) Tj ET', 'Education'],
    'a larger scale' => ['BT /F1 1 Tf 10 0 0 10 50 700 Tm (wri) Tj 1.5 0 Td (ting) Tj 2.3 0 Td (now) Tj ET', 'writing now'],
    'escaped brackets' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (R\\(D) Tj 1 0 0 1 65 700 Tm (\\)) Tj ET', 'R(D)'],
    'the next line' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (One) Tj 0 -14 Td (Two) Tj ET', "One\nTwo"],
    'no letter widths in the file' => ['BT /F1 10 Tf 1 0 0 1 50 700 Tm (My) Tj 1 0 0 1 63 700 Tm (work) Tj ET', 'My work', false],
]);

it('finds jobs, degrees and links in a PDF from LinkedIn, and saves nothing by itself', function () {
    $response = ($this->upload)(linkedinPdf())->assertOk()->assertSessionHasNoErrors();
    $found = $response->inertiaProps('found');

    expect($found['basics'])->toMatchArray([
        'headline' => 'Senior Lecturer in Hydrology at University of Lagos | Water security', 'country_code' => 'NG', 'city' => 'Lagos',
        'bio' => 'I study rivers and floods in West Africa. My group works with cities on early warning.',
    ])->and(array_map(fn (array $i) => [$i['section'], $i['data']['position_title'] ?? $i['data']['title'] ?? $i['data']['degree_name'] ?? $i['data']['value'], ($i['data']['organization'] ?? $i['data']['institution'] ?? ['name' => ''])['name']], $found['items']))->toBe([
        ['affiliations', 'Senior Lecturer', 'University of Lagos'],
        ['experience', 'Lecturer', 'University of Lagos'],
        ['experience', 'Postdoctoral Researcher', 'Delft University of Technology'],
        ['qualifications', 'Doctor of Philosophy - PhD', 'University of Leeds'],
        ['qualifications', 'Bachelor of Science - BS', 'University of Ibadan'],
        ['links', 'https://www.linkedin.com/in/amina-okafor-1a2b3c', ''],
    ])
        ->and($found['items'][1]['data'])->toMatchArray(['start_date' => '2018-09', 'end_date' => '2022-08', 'experience_type' => 'teaching', 'description' => 'Taught four courses a year.'])
        // The e-mail address in the file is not offered.
        ->and(json_encode($found))->not->toContain('example.org')
        ->and(OrganizationAffiliation::query()->count() + ProfessionalExperience::query()->count() + AcademicQualification::query()->count())->toBe(0)
        ->and(IndividualProfile::query()->where('user_id', $this->user->id)->value('headline'))->toBeNull();
});

it('deletes the uploaded file at once, also when it cannot be read', function (string $bytes, bool $readable) {
    $file = UploadedFile::fake()->createWithContent('cv.pdf', $bytes);
    $path = $file->getRealPath();
    expect(is_file($path))->toBeTrue();
    $response = $this->actingAs($this->user)->post('/app/profile/import', ['file' => $file]);
    $readable ? $response->assertOk() : $response->assertSessionHasErrors('file');
    clearstatcache();
    expect(is_file($path))->toBeFalse();
})->with([
    'readable' => [fn () => linkedinPdf(), true],
    'broken' => ["%PDF-1.4\n1 0 obj << /Broken", false],
    'no text' => [fn () => Pdf::loadHTML('<p></p>')->output(), false],
]);

it('reads Word files', function () {
    $file = wordFile(['Maria Silva', 'Lisbon, Portugal', 'Employment History', "Data Scientist, Example Analytics Ltd\tMarch 2021 – Present", 'Education', 'MSc Statistics, University of Porto, 2015 - 2017']);
    $found = ($this->upload)($file, 'cv.docx')->assertOk()->inertiaProps('found');
    expect($found['basics'])->toBe(['country_code' => 'PT', 'city' => 'Lisbon'])
        ->and(array_column($found['items'], 'section'))->toBe(['affiliations', 'qualifications']);
});

it('understands common layouts', function (string $text, array $expected) {
    expect(readResume($text))->toBe($expected);
})->with([
    'title and dates, then the employer' => ["WORK EXPERIENCE\nAssistant Professor Jul 2019 – Present\nPune University\n• Teaches chemistry.\nResearch Associate 03/2015 – 06/2019\nInstitute of Science, Bengaluru", [
        'affiliations | Assistant Professor | Pune University | 2019-07 | ', 'experience | Research Associate | Institute of Science, Bengaluru | 2015-03 | 2019-06',
    ]],
    'employer and title above the dates' => ["Experience\nHarbour Hospital\nSenior Nurse\nJanuary 2010 to May 2014\nWorked on the night team.", [
        'experience | Senior Nurse | Harbour Hospital | 2010-01 | 2014-05',
    ]],
    'dates first' => ["Employment\n2017 - 2021\nJunior Lecturer\nUniversity of Porto", ['experience | Junior Lecturer | University of Porto | 2017-01 | 2021-01']],
    'one line each' => ["Academic appointments\nProfessor of Economics, University of Ghana, Legon\t2018 – present\nVisiting Fellow, London School of Economics\tSept 2010 – June 2011", [
        'affiliations | Professor of Economics | University of Ghana | 2018-01 | ', 'experience | Visiting Fellow | London School of Economics | 2010-09 | 2011-06',
    ]],
    'degrees' => ["Education\nPhD, Economics, University of Cambridge, 2009\nM.Sc. in Physics, University of Hyderabad, 2009 - 2011\nBA (Hons) Economics, University of Ghana, 2003", [
        'qualifications | PhD | University of Cambridge |  | 2009', 'qualifications | M.Sc. | University of Hyderabad | 2009 | 2011', 'qualifications | BA (Hons) Economics | University of Ghana |  | 2003',
    ]],
    'awards, and no jobs from publications' => ["Honours and awards\n2019\tBest Teacher Award, University of Ghana\nPublications\nMensah, J. (2020). Trade. Journal of Examples, 2018 - 2019.", ['awards | Best Teacher Award | University of Ghana |  | 2019']],
    'links' => ["Ravi Menon\norcid.org/0000-0002-1825-0097\ngithub.com/ravimenon", ['links | orcid | 0000-0002-1825-0097 |  | ', 'links | github | https://github.com/ravimenon |  | ']],
    'nothing it knows' => ["Dear Sir or Madam,\nplease find my letter.", []],
]);

it('says when it filled in a month that the file does not give', function () {
    $items = fn (string $dates) => (new ResumeReader)->read(array_map(fn ($t) => ['text' => $t, 'size' => 0.0], ['Experience', "Engineer, Example Ltd {$dates}"]))['items'][0];
    expect($items('2011 - 2012'))->toHaveKey('note')->and($items('May 2011 - June 2012'))->not->toHaveKey('note');
});

it('saves what the member accepted', function () {
    $this->actingAs($this->user)->post('/app/profile/import/save', [
        'basics' => ['headline' => 'Hydrologist', 'country_code' => 'NG'],
        'interests' => ['Floods', 'Rivers'],
        'items' => [
            3 => ['section' => 'experience', 'data' => ['experience_type' => 'teaching', 'title' => 'Lecturer', 'organization' => ['name' => 'University of Lagos'], 'start_date' => '2018-09', 'is_current' => false]],
            7 => ['section' => 'links', 'data' => ['type' => 'github', 'value' => 'https://github.com/amina', 'visibility' => 'public']],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect('/app/profile/setup');

    $profile = IndividualProfile::query()->where('user_id', $this->user->id)->firstOrFail();
    expect($profile->only(['headline', 'country_code', 'city']))->toBe(['headline' => 'Hydrologist', 'country_code' => 'NG', 'city' => null])
        ->and(ProfessionalExperience::query()->where('user_id', $this->user->id)->sole()->title)->toBe('Lecturer')
        ->and(DB::table('profile_research_interests')->where('user_id', $this->user->id)->count())->toBe(2);
});

it('adds interests to the ones that are there', function () {
    $this->actingAs($this->user)->put('/app/profile/interests', ['interests' => ['Glaciers']]);
    $this->post('/app/profile/import/save', ['interests' => ['Floods']])->assertSessionHasNoErrors();
    expect($this->get('/app/profile/panel/interests')->inertiaProps('interests'))->toBe(['Glaciers', 'Floods']);
});

it('flags entries that look like one on the profile, with that entry', function () {
    $this->actingAs($this->user);
    $this->post('/app/profile/experience', ['experience_type' => 'teaching', 'title' => 'senior lecturer', 'organization' => ['name' => 'The University of Lagos'], 'is_current' => true])->assertSessionHasNoErrors();
    $this->post('/app/profile/qualifications', ['degree_level' => 'doctorate', 'degree_name' => 'PhD', 'institution' => ['name' => 'University of Leeds'], 'end_year' => 2015])->assertSessionHasNoErrors();
    // Another degree at the same place, and the same kind of job elsewhere, are no duplicates.
    $this->post('/app/profile/qualifications', ['degree_level' => 'masters', 'degree_name' => 'MSc', 'institution' => ['name' => 'University of Ibadan']])->assertSessionHasNoErrors();
    $this->post('/app/profile/experience', ['experience_type' => 'research', 'title' => 'Postdoctoral Researcher', 'organization' => ['name' => 'University of Leeds']])->assertSessionHasNoErrors();

    $flags = array_column(($this->upload)(linkedinPdf())->inertiaProps('found.items'), 'duplicate');
    expect(array_map(fn ($d) => $d !== null, $flags))->toBe([true, false, false, true, false, false])
        ->and($flags[0]['on_profile'])->toBeTrue()->and($flags[0]['text'])->toContain('senior lecturer')->toContain('The University of Lagos')
        ->and($flags[3]['text'])->toStartWith('PhD · University of Leeds');
});

it('flags an entry that the file lists twice', function () {
    $job = "Lecturer, University of Porto\tMay 2010 – June 2012";
    $items = ($this->upload)(wordFile(['Experience', $job, $job]), 'cv.docx')->inertiaProps('found.items');
    expect($items[0]['duplicate'])->toBeNull()->and($items[1]['duplicate'])->toBe(['on_profile' => false, 'text' => 'Lecturer · University of Porto']);
});

it('adds nothing when one entry has a mistake, and says which', function () {
    $this->actingAs($this->user)->post('/app/profile/import/save', [
        'basics' => ['headline' => 'Hydrologist'],
        'items' => [
            0 => ['section' => 'awards', 'data' => ['title' => 'Prize']],
            4 => ['section' => 'qualifications', 'data' => ['degree_level' => 'other', 'degree_name' => '', 'institution' => ['name' => 'X University']]],
        ],
    ])->assertSessionHasErrors(['items.4.degree_name'])->assertSessionDoesntHaveErrors(['items.0.title']);
    expect(DB::table('awards')->count())->toBe(0)->and(IndividualProfile::query()->where('user_id', $this->user->id)->value('headline'))->toBeNull();
});

it('refuses other sections, other files, files over the limit and visitors', function () {
    $this->post('/app/profile/import')->assertRedirect('/login');
    $this->actingAs($this->user)->post('/app/profile/import/save', ['items' => [['section' => 'contact', 'data' => ['type' => 'email', 'value' => 'a@example.org']]]])->assertSessionHasErrors('items.0.section');
    ($this->upload)('just text', 'cv.txt')->assertSessionHasErrors('file');
    $this->post('/app/profile/import', ['file' => UploadedFile::fake()->create('cv.pdf', 5121, 'application/pdf')])->assertSessionHasErrors('file');
});

it('links an institution when exactly one in ROR has that name', function () {
    rorTestRecord('https://ror.org/00000aa11', ['name' => 'University of Leeds']);
    rorTestRecord('https://ror.org/00000aa22', ['name' => 'University of Ibadan']);
    rorTestRecord('https://ror.org/00000aa33', ['name' => 'University of Ibadan']);
    $items = ($this->upload)(linkedinPdf())->inertiaProps('found.items');
    expect($items[3]['data']['institution']['ror_id'])->toBe('https://ror.org/00000aa11')->and($items[4]['data']['institution']['ror_id'])->toBeNull();
});

it('refuses a file with a virus', function () {
    $this->mock(VirusScanner::class)->shouldReceive('scan')->once()->andReturn(ScanResult::Infected);
    ($this->upload)(linkedinPdf())->assertSessionHasErrors(['file' => 'Our virus scanner refused this file.']);
});
