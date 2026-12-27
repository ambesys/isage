<?php

use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Verification\Services\PdfCheck;

function pdfWith(string $objects): string
{
    return "%PDF-1.7\n1 0 obj << /Type /Catalog >> endobj\n{$objects}\n%%EOF";
}

function objectStream(string $content, string $type = '/Type /ObjStm', string $filter = '/Filter /FlateDecode', ?string $data = null): string
{
    $data ??= gzcompress($content);

    return pdfWith("7 0 obj << {$type} /N 1 /First 5 {$filter} /Length ".strlen($data).">>\nstream\r\n{$data}\r\nendstream endobj");
}

it('accepts ordinary PDFs', function (Closure $pdf) {
    expect((new PdfCheck)->problem($pdf()))->toBeNull();
})->with([
    'made by a PDF library' => fn () => Pdf::loadHTML('<h1>Letter</h1><p>Text</p>')->output(),
    'compressed objects' => fn () => objectStream('5 0 << /Type /Font /BaseFont /Times >>'),
    'only sets the first view' => fn () => pdfWith('2 0 obj << /OpenAction [3 0 R /Fit] >> endobj'),
    'picture data that looks like short names' => fn () => pdfWith("2 0 obj << /Length 40 >>\nstream\n\x01/JS\x02\x03 /AA\x04 /XFA\x05\nendstream endobj"),
    'a link' => fn () => pdfWith('2 0 obj << /S /URI /URI (https://example.org) >> endobj'),
]);

it('refuses PDFs that act, are locked or cannot be read', function (Closure $pdf, string $message) {
    expect((new PdfCheck)->problem($pdf()))->toContain($message);
})->with([
    'script' => [fn () => pdfWith('2 0 obj << /S /JavaScript /JS (app.alert(1)) >> endobj'), 'scripts'],
    'script with coded name' => [fn () => pdfWith('2 0 obj << /S /J#61vaScript >> endobj'), 'scripts'],
    'script only as /JS' => [fn () => pdfWith('2 0 obj << /JS 4 0 R >> endobj'), 'scripts'],
    'program' => [fn () => pdfWith('2 0 obj << /S /Launch >> endobj'), 'scripts'],
    'opening action' => [fn () => pdfWith('2 0 obj << /OpenAction << /S /URI >> >> endobj'), 'scripts'],
    'attachment' => [fn () => pdfWith('2 0 obj << /EmbeddedFiles 3 0 R >> endobj'), 'attachments'],
    'hidden in compressed objects' => [fn () => objectStream('5 0 << /S /JavaScript /JS (x) >>'), 'scripts'],
    'hidden, with a coded type' => [fn () => objectStream('5 0 << /S /J#53 /S /#4aavaScript >>', '/Type /Obj#53tm'), 'scripts'],
    'hidden, without its type' => [fn () => objectStream('5 0 << /S /Launch >>', ''), 'scripts'],
    'hidden, not compressed' => [fn () => objectStream('', filter: '', data: '5 0 << /S /Launch >>'), 'scripts'],
    'unusual compression' => [fn () => objectStream('x', filter: '/Filter [/ASCIIHexDecode /FlateDecode]'), 'could not be checked'],
    'damaged compression' => [fn () => objectStream('x', data: 'not compressed'), 'could not be checked'],
    'unpacks to a huge size' => [fn () => objectStream(str_repeat('a', 60 * 1024 * 1024)), 'could not be checked'],
    'password' => [fn () => pdfWith('2 0 obj << /Encrypt 9 0 R >> endobj'), 'Password-protected'],
    'not a PDF' => [fn () => 'GIF89a', 'not a valid PDF'],
]);
