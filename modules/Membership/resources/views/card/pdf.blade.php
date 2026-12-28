<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $brandName }} membership card {{ $memberId }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "certificate text", "DejaVu Serif", serif; color: #1f2430; line-height: 0.95; }
    .display { font-family: "certificate display", "DejaVu Serif", serif; }
    .card { position: absolute; left: {{ $a4 ? '62.2mm' : '0' }}; top: {{ $a4 ? '45mm' : '0' }}; width: 85.6mm; height: 54mm; background: #fcfaf4; overflow: hidden; }
    .card > div, .card > img { position: absolute; }
    .band { left: 0; top: 0; width: 85.6mm; height: 11mm; background: {{ $primary }}; }
    .band-line { left: 0; top: 11mm; width: 85.6mm; height: 0.7mm; background: {{ $accent }}; }
    .logo { left: 5mm; top: 2.2mm; height: 6.6mm; width: auto; }
    .brand { left: {{ $logo ? '14mm' : '5mm' }}; top: 2.6mm; font-size: 15pt; font-weight: bold; line-height: 0.8; color: #ffffff; }
    .kind { right: 5mm; top: 4.1mm; width: 40mm; text-align: right; font-size: 7pt; letter-spacing: 0.8pt; text-transform: uppercase; color: #ffffff; }
    .photo { left: 5mm; top: 15mm; width: 18mm; height: 18mm; border: 0.3mm solid {{ $accent }}; }
    .text { left: {{ $photo ? '26mm' : '5mm' }}; top: 14.5mm; width: {{ $textWidth }}mm; white-space: nowrap; }
    .name { font-size: {{ $name['size'] }}pt; line-height: 0.85; color: {{ $primary }}; }
    .category { margin-top: 1mm; font-size: 7.5pt; color: {{ $goldText }}; }
    .id { margin-top: 1.8mm; font-size: 8pt; }
    .since { margin-top: 0.8mm; font-size: 6.5pt; color: #4a4f5c; }
    .affiliation { margin-top: 1.6mm; }
    .checked { margin-top: 0.4mm; color: #4a4f5c; }
    .qr { right: 5mm; top: 15mm; width: 16mm; text-align: center; font-size: 5.5pt; color: #4a4f5c; }
    .qr img { width: 16mm; height: 16mm; margin-bottom: 0.8mm; }
    .small { left: 5mm; right: 5mm; bottom: 2.4mm; width: 75.6mm; font-size: 5pt; line-height: 0.95; color: #4a4f5c; text-align: center; }
    .cut { position: absolute; left: 62.2mm; top: 45mm; width: 85.6mm; height: 54mm; border: 0.2mm dashed #8a8f99; }
    .sheet { position: absolute; left: 30mm; right: 30mm; font-size: 11pt; line-height: 1.05; }
    .sheet h1 { margin: 0; font-size: 22pt; font-weight: normal; color: {{ $primary }}; text-align: center; }
    .sheet h2 { margin: 0 0 2mm; font-size: 13pt; font-weight: normal; color: {{ $primary }}; }
    .sheet p { margin: 0 0 2.5mm; }
</style>
</head>
<body>
<div class="card">
    <div class="band"></div><div class="band-line"></div>
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <div class="brand display">{{ $brandName }}</div>
    <div class="kind">Membership card</div>
    @if ($photo)<img class="photo" src="{{ $photo }}" alt="Photo provided by the member">@endif
    <div class="text">
        <div class="name display">{!! implode('<br>', array_map(e(...), $name['lines'])) !!}</div>
        <div class="category">Member · {{ $category }}</div>
        <div class="id">{{ $idLabel }} {{ $memberId }}</div>
        @if ($since)<div class="since">Member since {{ $since }}</div>@endif
        @if ($affiliation)
            <div class="affiliation" style="font-size: {{ $affiliation['organization']['size'] }}pt">{!! implode('<br>', array_map(e(...), $affiliation['organization']['lines'])) !!}</div>
            <div class="checked" style="font-size: {{ $affiliation['checked']['size'] }}pt">{!! implode('<br>', array_map(e(...), $affiliation['checked']['lines'])) !!}</div>
        @endif
    </div>
    <div class="qr"><img src="{{ $qr }}" alt="QR code linking to the verification page">Scan for the<br>current status</div>
    <div class="small">@if ($photo)Photo provided by the member. @endif{{ $brandName }} does not verify legal identity. Issued {{ $issued }}.</div>
</div>
@if ($a4)
<div class="cut"></div>
<div class="sheet" style="top: 20mm;"><h1 class="display">{{ $brandName }} membership card</h1></div>
<div class="sheet" style="top: 103mm; text-align: center; font-size: 9pt; color: #4a4f5c;">Print at 100% and cut along the dashed line.</div>
<div class="sheet" style="top: 118mm;">
    <h2 class="display">Check the current status</h2>
    <p>Scan the QR code, or enter {{ $idLabel }} {{ $memberId }} at {{ $verifyPage }}. The card shows the situation on {{ $issued }}; the page always shows the current one.</p>
    @if ($affiliations)
        <h2 class="display" style="margin-top: 7mm;">Confirmed affiliations</h2>
        @foreach (array_slice($affiliations, 0, 6) as $row)<p>{{ $row['organization'] }}<br><span style="font-size: 9pt; color: #4a4f5c;">{{ $row['checked'] }}</span></p>@endforeach
    @endif
    <h2 class="display" style="margin-top: 7mm;">What this card means</h2>
    <p>It confirms membership of {{ $brandName }} only. It is not proof of identity, an academic qualification or a licence.@if ($photo) The photo was provided by the member.@endif {{ $brandName }} does not verify legal identity.</p>
</div>
@endif
</body>
</html>
