@php
    // Long names use smaller text so nothing runs into the details below.
    $length = mb_strlen($name);
    $longName = $length > 60;
    $nameSize = match (true) { $length > 110 => '11pt', $length > 60 => '15pt', $length > 34 => '19pt', default => '25pt' };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $brandName }} membership certificate {{ $certificateId }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #1a1a1a; background: #f7f4ec; font-size: 11pt; }
    .frame { position: absolute; top: 14mm; left: 14mm; right: 14mm; bottom: 14mm; border: 2.5pt solid {{ $primary }}; padding: 12mm 16mm; }
    .inner { position: absolute; top: 17mm; left: 17mm; right: 17mm; bottom: 17mm; border: 0.75pt solid {{ $accent }}; }
    .content { position: absolute; top: {{ $logo ? '23mm' : '28mm' }}; left: 30mm; right: 30mm; text-align: center; }
    .logo { max-height: 16mm; max-width: 70mm; margin-bottom: 2mm; }
    .brand, .title, .name { font-family: "DejaVu Serif", serif; }
    .brand { font-size: 17pt; font-weight: bold; color: {{ $primary }}; }
    .title { font-size: 27pt; margin: {{ $logo ? '3mm' : '6mm' }} 0 0; color: {{ $primary }}; }
    .rule { width: 42mm; margin: 4mm auto 5mm; border-top: 1.5pt solid {{ $accent }}; }
    .label { font-size: 9pt; text-transform: uppercase; letter-spacing: 1pt; color: #555; }
    .name { font-size: {{ $nameSize }}; font-weight: bold; margin: 2mm 0 3mm; }
    .body { margin: 0 6mm; font-size: {{ $longName ? '9pt' : '11.5pt' }}; line-height: {{ $longName ? '1.35' : '1.5' }}; }
    table.meta { position: absolute; left: 73mm; top: 127.5mm; border-collapse: collapse; font-size: 9.5pt; }
    table.meta td { padding: 0.8mm 4mm 0.8mm 0; vertical-align: top; }
    table.meta td.k { color: #555; }
    .qr { position: absolute; left: 28mm; top: 127.5mm; width: 34mm; text-align: center; font-size: 7pt; color: #555; }
    .qr img { width: 34mm; height: 34mm; }
    /* Keeps at least four modules of empty space beside the QR code, so it scans. */
    .divider { position: absolute; left: 67.5mm; top: 127.5mm; height: 38mm; border-left: 0.75pt solid {{ $accent }}; }
    .seal { position: absolute; right: 28mm; top: 127mm; width: 38mm; }
    .seal img { width: 38mm; height: auto; }
    .disclaimer { position: absolute; left: 28mm; right: 28mm; top: 173mm; font-size: 7.5pt; color: #444; line-height: 1.35; border-top: 0.5pt solid {{ $accent }}; padding-top: 2mm; }
</style>
</head>
<body>
<div class="frame"></div>
<div class="inner"></div>
<div class="content">
    @if ($logo)<div><img class="logo" src="{{ $logo }}" alt=""></div>@endif
    <div class="brand">{{ $brandName }}</div>
    <div class="title">Certificate of Membership</div>
    <div class="rule"></div>
    <div class="label">{{ $holderLabel }}</div>
    <div class="name">{{ $name }}</div>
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
<div class="disclaimer">{{ $disclaimer }}</div>
</body>
</html>
