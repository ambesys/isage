@php
    // Long names use smaller text so nothing runs into the details below.
    $length = mb_strlen($name);
    $longName = $length > 60;
    $nameSize = match (true) { $length > 110 => '13pt', $length > 60 => '17pt', $length > 34 => '23pt', default => '31pt' };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $brandName }} membership certificate {{ $certificateId }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    /* This font already includes space between lines, so line heights are small.
       Letters that the first font does not have come from the next one, so names in other scripts still work. */
    body { margin: 0; font-family: "certificate text", "DejaVu Serif", "DejaVu Sans", serif; color: #1f2430; background: #fcfaf4; font-size: 11pt; line-height: 0.95; }
    .display { font-family: "certificate display", "DejaVu Serif", "DejaVu Sans", serif; }
    .art { position: absolute; left: 0; top: 0; width: 297mm; height: 210mm; }
    .logo { position: absolute; left: 27mm; top: 25mm; height: 17mm; }
    .logo img { height: 17mm; width: auto; max-width: 60mm; }
    .brand { position: absolute; left: {{ $logo ? '48mm' : '27mm' }}; top: 24.2mm; width: 120mm; }
    .brand .display { font-size: 25pt; line-height: 0.75; color: {{ $primary }}; }
    .brand .tagline { margin-top: 1mm; font-size: 11pt; line-height: 0.9; font-style: italic; color: #5b5340; }
    .contact { position: absolute; left: 29mm; right: 29mm; top: 168.5mm; text-align: center; font-size: 10pt; line-height: 0.95; color: {{ $primary }}; }
    .contact .dot { color: {{ $accent }}; }
    .content { position: absolute; top: 48mm; left: 34mm; right: 34mm; text-align: center; }
    .title { font-size: 37pt; line-height: 0.8; color: {{ $primary }}; }
    .rule { height: 4mm; margin: 1.5mm 0 4mm; }
    .label { font-size: 9.5pt; letter-spacing: 1.6pt; text-transform: uppercase; color: #6d5a2c; }
    .name { font-size: {{ $nameSize }}; line-height: 0.85; margin: 1.5mm 0 2.5mm; color: #14171f; }
    .body { margin: 0 14mm; font-size: {{ $longName ? '10pt' : '12.5pt' }}; line-height: {{ $longName ? '0.9' : '1.0' }}; }
    .qr { position: absolute; left: 29mm; top: 125mm; width: 34mm; text-align: center; font-size: 8pt; color: #4a4f5c; }
    .qr img { width: 34mm; height: 34mm; }
    /* Keeps at least four modules of empty space beside the QR code, so it scans. */
    .divider { position: absolute; left: 69mm; top: 125mm; height: 38mm; border-left: 0.75pt solid {{ $accent }}; }
    table.meta { position: absolute; left: 75mm; top: 123.5mm; border-collapse: collapse; font-size: 10.5pt; }
    table.meta td { padding: 0.55mm 5mm 0.55mm 0; vertical-align: top; }
    table.meta td.k { color: #6a6455; }
    table.meta strong { font-family: "certificate display", "DejaVu Serif", "DejaVu Sans", serif; }
    .seal { position: absolute; right: 28mm; top: 121mm; width: 43mm; }
    .seal img { width: 43mm; height: auto; }
    .disclaimer { position: absolute; left: 29mm; right: 29mm; top: 174.5mm; font-size: 8pt; line-height: 0.85; color: #4a4f5c; text-align: center; }
</style>
</head>
<body>
<img class="art" src="{{ $art }}" alt="">
@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif
<div class="brand">
    <div class="display">{{ $brandName }}</div>
    @if ($tagline)<div class="tagline">{{ $tagline }}</div>@endif
</div>
<div class="content">
    <div class="title display">Certificate of Membership</div>
    <div class="rule"><img src="{{ $rule }}" alt="" style="width: 110mm; height: 4mm; margin: 0 auto;"></div>
    <div class="label">{{ $holderLabel }}</div>
    <div class="name display">{{ $name }}</div>
    <div class="body">{!! nl2br(e($body)) !!}</div>
</div>
<div class="qr"><img src="{{ $qr }}" alt="QR code linking to the verification page"><br>Scan to verify</div>
<div class="divider"></div>
<table class="meta">
    <tr><td class="k">{{ $idLabel }}</td><td><strong>{{ $memberId }}</strong></td></tr>
    <tr><td class="k">Category</td><td>{{ $category }}</td></tr>
    <tr><td class="k">Issued</td><td>{{ $issued }}</td></tr>
    <tr><td class="k">Status at issue</td><td>{{ $statusAtIssue }} (check the live status online)</td></tr>
    <tr><td class="k">Certificate ID</td><td>{{ $certificateId }}</td></tr>
    <tr><td class="k">Verify</td><td>{{ $verifyUrl }}</td></tr>
</table>
@if ($seal)<div class="seal"><img src="{{ $seal }}" alt=""></div>@endif
<div class="contact">
    @foreach (array_filter([$formalName, $website, $contact]) as $line)@if (! $loop->first)<span class="dot">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif{{ $line }}@endforeach
</div>
<div class="disclaimer">{{ $disclaimer }}</div>
</body>
</html>
