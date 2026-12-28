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
    .card { position: absolute; left: {{ $a4 ? '78mm' : '0' }}; top: {{ $a4 ? '38mm' : '0' }}; width: 54mm; height: 85.6mm; background: #fcfaf4; overflow: hidden; }
    .card > div, .card > img { position: absolute; }
    .band { left: 0; top: 0; width: 54mm; height: 16mm; background: {{ $primary }}; }
    .band-line { left: 0; top: 16mm; width: 54mm; height: 0.8mm; background: {{ $accent }}; }
    .brand { left: 0; top: 2.4mm; width: 54mm; text-align: center; font-size: 17pt; font-weight: bold; line-height: 0.8; color: #ffffff; }
    .brand img { height: 7.4mm; width: auto; vertical-align: middle; margin-right: 1.6mm; }
    .kind { left: 0; top: 11.4mm; width: 54mm; text-align: center; font-size: 6pt; letter-spacing: 1.2pt; text-transform: uppercase; color: #ffffff; }
    .photo { left: 15.7mm; top: 18.8mm; width: 21.6mm; height: 21.6mm; border: 0.5mm solid {{ $accent }}; }
    .text { left: 4mm; top: 41.6mm; width: 46mm; text-align: center; white-space: nowrap; }
    .name { font-size: {{ $name['size'] }}pt; line-height: 0.85; color: {{ $primary }}; }
    .category { margin-top: 0.8mm; font-size: 7.5pt; color: {{ $goldText }}; }
    .affiliation { margin-top: 1mm; }
    .checked { margin-top: 0.3mm; color: #4a4f5c; }
    .fact { left: 4mm; width: 30mm; font-size: 6pt; line-height: 0.8; white-space: nowrap; color: #4a4f5c; }
    .member-id { left: 4mm; top: 67.2mm; width: 30mm; font-size: 10pt; line-height: 0.8; font-weight: bold; white-space: nowrap; color: {{ $primary }}; }
    .qr { right: 4mm; top: 63.8mm; width: 15mm; height: 15mm; }
    .small { left: 3mm; bottom: 1.8mm; width: 48mm; font-size: 4.8pt; line-height: 0.95; color: #4a4f5c; text-align: center; }
    .cut { position: absolute; left: 78mm; top: 38mm; width: 54mm; height: 85.6mm; border: 0.2mm dashed #8a8f99; }
    .sheet { position: absolute; left: 30mm; right: 30mm; font-size: 11pt; line-height: 1.05; }
    .sheet h1 { margin: 0; font-size: 22pt; font-weight: normal; color: {{ $primary }}; text-align: center; }
    .sheet h2 { margin: 0 0 2mm; font-size: 13pt; font-weight: normal; color: {{ $primary }}; }
    .sheet p { margin: 0 0 2.5mm; }
</style>
</head>
<body>
<div class="card">
    <div class="band"></div><div class="band-line"></div>
    <div class="brand display">@if ($logo)<img src="{{ $logo }}" alt="">@endif{{ $brandName }}</div>
    <div class="kind">Membership card</div>
    <img class="photo" src="{{ $picture }}" alt="{{ $hasPhoto ? 'Photo provided by the member' : '' }}">
    <div class="text">
        <div class="name display">{!! implode('<br>', array_map(e(...), $name['lines'])) !!}</div>
        <div class="category">Member · {{ $category }}</div>
        @if ($affiliation)
            <div class="affiliation" style="font-size: {{ $affiliation['organization']['size'] }}pt">{!! implode('<br>', array_map(e(...), $affiliation['organization']['lines'])) !!}</div>
            <div class="checked" style="font-size: {{ $affiliation['checked']['size'] }}pt">{!! implode('<br>', array_map(e(...), $affiliation['checked']['lines'])) !!}</div>
        @endif
    </div>
    <div class="fact" style="top: 64.4mm">{{ $idLabel }}</div>
    <div class="member-id">{{ $memberId }}</div>
    @if ($since)<div class="fact" style="top: 72.4mm">Member since {{ $since }}</div>@endif
    <div class="fact" style="top: 75.6mm">Issued {{ $issued }}</div>
    <img class="qr" src="{{ $qr }}" alt="QR code linking to the verification page">
    <div class="small">Scan for the current status. @if ($hasPhoto)Photo provided by the member. @endif{{ $brandName }} does not verify legal identity.</div>
</div>
@if ($a4)
<div class="cut"></div>
<div class="sheet" style="top: 20mm;"><h1 class="display">{{ $brandName }} membership card</h1></div>
<div class="sheet" style="top: 126mm; text-align: center; font-size: 9pt; color: #4a4f5c;">Print at 100% and cut along the dashed line.</div>
<div class="sheet" style="top: 138mm;">
    <h2 class="display">Check the current status</h2>
    <p>Scan the QR code, or enter {{ $idLabel }} {{ $memberId }} at {{ $verifyPage }}. The card shows the situation on {{ $issued }}; the page always shows the current one.</p>
    <h2 class="display" style="margin-top: 7mm;">What this card means</h2>
    <p>It confirms membership of {{ $brandName }} only. It is not proof of identity, an academic qualification or a licence.@if ($hasPhoto) The photo was provided by the member.@endif {{ $brandName }} does not verify legal identity.</p>
    @if ($affiliations)
        <h2 class="display" style="margin-top: 7mm;">Confirmed affiliations</h2>
        @foreach (array_slice($affiliations, 0, 6) as $row)<p>{{ Str::limit($row['organization'], 70) }}<br><span style="font-size: 9pt; color: #4a4f5c;">{{ $row['checked'] }}</span></p>@endforeach
    @endif
</div>
@endif
</body>
</html>
