<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $brandName }} membership card {{ $memberId }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "certificate text", "DejaVu Serif", serif; color: #1f2430; line-height: 0.9; }
    .display { font-family: "certificate display", "DejaVu Serif", serif; }
    .side { position: absolute; width: 85.6mm; height: 54mm; background: {{ $paper }}; overflow: hidden; }
    .next { page-break-before: always; height: 1mm; font-size: 1pt; }
    .side div, .side img { position: absolute; }
    .side .flow div { position: static; }
    .side .flow img, .side .brand img { position: static; }
    .band { left: 0; top: 0; width: 85.6mm; height: 10mm; background: {{ $primary }}; }
    .band-line { left: 0; top: 10mm; width: 85.6mm; height: 0.7mm; background: {{ $accent }}; }
    .brand { left: 5mm; top: 1.9mm; width: 45mm; font-size: 16pt; font-weight: bold; line-height: 0.8; color: #ffffff; white-space: nowrap; }
    .brand img { height: 7mm; width: auto; vertical-align: middle; margin-right: 1.6mm; }
    .kind { right: 5mm; top: 3.4mm; width: 40mm; text-align: right; font-size: 7.5pt; letter-spacing: 0.8pt; color: #ffffff; }
    .photo { left: 5mm; top: 14mm; width: 19mm; height: 19mm; }
    .initials { left: 5mm; top: 14mm; width: 19mm; height: 19mm; border-radius: 9.5mm; background: {{ $primary }}; }
    .letters { left: 5mm; top: 19mm; width: 19mm; text-align: center; font-size: 20pt; line-height: 0.8; color: #ffffff; }
    .text { left: 28mm; top: 13mm; width: 53mm; white-space: nowrap; }
    .name { font-size: {{ $name['size'] }}pt; line-height: 0.8; color: {{ $primary }}; }
    .category { margin-top: 0.8mm; font-size: 8.5pt; line-height: 0.8; color: {{ $primary }}; }
    .affiliation { margin-top: 1mm; line-height: 0.8; color: #4a4f5c; }
    .tick { width: 1.9mm; height: 1.9mm; }
    .label { top: 39.9mm; font-size: 6.5pt; white-space: nowrap; color: #4a4f5c; }
    .value { top: 43.1mm; font-size: 7.5pt; white-space: nowrap; color: #1f2430; }
    .member-id { left: 5mm; top: 42.3mm; font-size: 10.5pt; font-weight: bold; white-space: nowrap; color: {{ $primary }}; }
    .qr-paper { left: {{ $qrBox['x'] }}mm; top: {{ $qrBox['y'] }}mm; width: {{ $qrBox['edge'] }}mm; height: {{ $qrBox['edge'] }}mm; background: #ffffff; }
    .qr { left: {{ $qrBox['x'] + $qrBox['margin'] }}mm; top: {{ $qrBox['y'] + $qrBox['margin'] }}mm; width: {{ $qrBox['edge'] - 2 * $qrBox['margin'] }}mm; height: {{ $qrBox['edge'] - 2 * $qrBox['margin'] }}mm; }
    .small { left: 5mm; top: 49.7mm; width: 75.6mm; font-size: 6pt; white-space: nowrap; color: #4a4f5c; }
    .back { left: 5mm; top: 2.6mm; width: 75.6mm; font-size: 6.5pt; line-height: 0.76; }
    .back .title { font-size: 8.5pt; color: {{ $primary }}; margin-bottom: 0.6mm; }
    .back .row { margin-top: 0.7mm; white-space: nowrap; }
    .back .checked { font-size: 6pt; color: #4a4f5c; }
    .foot-line { left: 5mm; top: 45.8mm; width: 75.6mm; height: 0.25mm; background: {{ $accent }}; }
    .verify { left: 5mm; top: 46.5mm; width: 75.6mm; white-space: nowrap; color: {{ $primary }}; }
    .society { left: 5mm; top: 49.7mm; width: 75.6mm; white-space: nowrap; color: #4a4f5c; }
    .staging { left: 0; top: 22mm; width: 85.6mm; text-align: center; font-size: 20pt; font-weight: bold; white-space: nowrap; color: #b42318; opacity: 0.28; transform: rotate(-20deg); }
    .mark { position: absolute; background: #6b7280; }
    .fold { position: absolute; left: 105mm; width: 0; height: 5mm; border-left: 0.2mm dashed #6b7280; }
    .sheet { position: absolute; left: 19.4mm; width: 171.2mm; text-align: center; font-size: 10pt; color: #4a4f5c; }
</style>
</head>
<body>
@php
    $lines = fn (array $text) => implode('<br>', array_map(e(...), $text['lines']));
    [$left, $top] = $a4 ? [19.4, 45] : [0, 0];
@endphp
<div class="side" style="left: {{ $left }}mm; top: {{ $top }}mm;">
    <div class="band"></div><div class="band-line"></div>
    <div class="brand display">@if ($logo)<img src="{{ $logo }}" alt="">@endif{{ $brandName }}</div>
    <div class="kind">Membership card</div>
    @if ($photo)
        <img class="photo" src="{{ $photo }}" alt="Photo provided by the member">
    @else
        <div class="initials"></div><div class="letters display">{{ $initials }}</div>
    @endif
    <div class="text flow">
        <div class="name display">{!! $lines($name) !!}</div>
        <div class="category">Member · {{ $category }}</div>
        @if ($affiliation)<div class="affiliation" style="font-size: {{ $affiliation['size'] }}pt">{!! $lines($affiliation) !!} <img class="tick" src="{{ $tick }}" alt="confirmed"></div>@endif
    </div>
    <div class="label" style="left: 5mm">{{ $idLabel }}</div><div class="member-id">{{ $memberId }}</div>
    @if ($since)<div class="label" style="left: 28mm">Member since</div><div class="value" style="left: 28mm">{{ $since }}</div>@endif
    <div class="label" style="left: 45mm">Issued</div><div class="value" style="left: 45mm">{{ $issued }}</div>
    @if ($watermark)<div class="staging display">{{ $watermark }}</div>@endif
    <div class="qr-paper"></div><img class="qr" src="{{ $qr }}" alt="QR code linking to the verification page">
    <div class="small">@if ($photo)Photo provided by the member. @endif{{ $brandName }} does not verify legal identity.</div>
</div>
@if (! $a4)<div class="next">&nbsp;</div>@endif
<div class="side" style="left: {{ $a4 ? $left + 85.6 : 0 }}mm; top: {{ $top }}mm;">
    <div class="back flow">
        <div class="title display">What this card means</div>
        <div>Shows membership of {{ $brandName }} on the day of issue. It is not proof of identity, qualifications or a licence.</div>
        @if ($affiliations || $more)
            <div class="title display" style="margin-top: 1.2mm; margin-bottom: 0;">Affiliations</div>
            @foreach ($affiliations as $row)
                <div class="row"><div style="font-size: {{ $row['organization']['size'] }}pt">{!! $lines($row['organization']) !!}</div><div class="checked"><img class="tick" src="{{ $tick }}" alt=""> {{ $row['checked'] }}</div></div>
            @endforeach
            @if ($more)<div class="row checked">+{{ $more }} more not listed here</div>@endif
        @endif
    </div>
    @if ($watermark)<div class="staging display">{{ $watermark }}</div>@endif
    <div class="foot-line"></div>
    <div class="verify" style="font-size: {{ $check['size'] }}pt">{!! $lines($check) !!}</div>
    <div class="society" style="font-size: {{ $society['size'] }}pt">{!! $lines($society) !!}</div>
</div>
@if ($a4)
    @foreach ([19.4, 190.6] as $x)@foreach ([38, 101] as $y)<div class="mark" style="left: {{ $x }}mm; top: {{ $y }}mm; width: 0.2mm; height: 5mm;"></div>@endforeach @endforeach
    @foreach ([12.4, 192.6] as $x)@foreach ([45, 99] as $y)<div class="mark" style="left: {{ $x }}mm; top: {{ $y }}mm; width: 5mm; height: 0.2mm;"></div>@endforeach @endforeach
    <div class="fold" style="top: 38mm"></div><div class="fold" style="top: 101mm"></div>
    <div class="sheet display" style="top: 20mm; font-size: 20pt; color: {{ $primary }};">{{ $brandName }} membership card</div>
    <div class="sheet" style="top: 112mm;">Print at 100% (actual size). Cut along the solid marks, then fold at the dashed marks.</div>
@endif
</body>
</html>
