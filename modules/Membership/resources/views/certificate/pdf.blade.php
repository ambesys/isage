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
    body { margin: 0; font-family: "certificate text", "DejaVu Serif", "DejaVu Sans", serif; color: #1f2430; background: #ffffff; font-size: 11pt; line-height: 0.95; }
    .display { font-family: "certificate display", "DejaVu Serif", "DejaVu Sans", serif; }
    .art { position: absolute; left: 0; top: 0; width: 297mm; height: 210mm; }
    .head { position: absolute; left: 34mm; right: 34mm; top: 21mm; text-align: center; }
    .head table { margin: 0 auto; border-collapse: collapse; }
    .head td { padding: 0; vertical-align: middle; }
    .head img { height: 14mm; width: auto; max-width: 60mm; }
    .head .brand { padding-left: {{ $logo ? '4mm' : '0' }}; font-size: 29pt; line-height: 0.75; color: {{ $primary }}; }
    .head .tagline { margin-top: 1.5mm; font-size: 14pt; line-height: 0.9; font-style: italic; color: {{ $goldText }}; }
    .contact { position: absolute; left: 29mm; right: 29mm; top: 174.5mm; text-align: center; font-size: 10pt; line-height: 0.95; color: {{ $primary }}; }
    .contact .dot { color: {{ $accent }}; }
    .content { position: absolute; top: 47mm; left: 34mm; right: 34mm; text-align: center; }
    .title { font-size: 35pt; line-height: 0.8; color: {{ $primary }}; }
    .rule { height: 4mm; margin: 1.5mm 0 3mm; }
    .label { font-size: 10pt; letter-spacing: 2pt; text-transform: uppercase; color: {{ $goldText }}; }
    .name { font-size: {{ $nameSize }}pt; line-height: 0.85; margin: {{ count($nameLines) > 1 ? '3mm 0 2.5mm' : '4mm 0 3.5mm' }}; white-space: nowrap; color: #14171f; }
    .body { font-size: 12.5pt; line-height: 1.0; }
    .category { font-family: "certificate medium", "DejaVu Serif", "DejaVu Sans", serif; }
    .id { margin: 0 0 4mm; font-size: 9.5pt; line-height: 0.9; letter-spacing: 1.6pt; color: #5b606c; }
    /* Bottom row: three blocks, the outer two at the same distance from the middle. */
    .proof { position: absolute; left: 20mm; top: 132.5mm; width: 56mm; text-align: center; font-size: 8pt; line-height: 0.9; color: #4a4f5c; }
    .proof img { width: 26mm; height: 26mm; margin-bottom: 1mm; }
    .proof .code { margin-top: 1mm; font-size: 9pt; letter-spacing: 0.4pt; color: #14171f; }
    .seal { position: absolute; left: 131.5mm; top: 133mm; width: 34mm; }
    .seal img { width: 34mm; height: auto; }
    .signature { position: absolute; left: 221mm; top: {{ $signerName === '' ? '148mm' : '140mm' }}; width: 56mm; text-align: center; line-height: 0.9; }
    .signature .who { height: 8mm; font-size: {{ mb_strlen($signerName) > 24 ? 10 : 14 }}pt; color: #14171f; }
    .signature .role { border-top: 0.75pt solid {{ $accent }}; padding: 2mm 0 2.5mm; font-size: 9.5pt; color: #4a4f5c; }
    .signature .issued { font-size: 9.5pt; color: #14171f; }
    .footrule { position: absolute; left: 88.5mm; width: 120mm; top: 180.5mm; border-top: 0.5pt solid {{ $accent }}; }
    /* Still 7 pt when a printer shrinks the page a little to fit. */
    .disclaimer { position: absolute; left: 22mm; right: 22mm; top: 182.5mm; font-size: 7.5pt; line-height: 0.85; color: #4a4f5c; text-align: center; }
</style>
</head>
<body>
<img class="art" src="{{ $art }}" alt="">
<div class="head">
    <table><tr>
        @if ($logo)<td><img src="{{ $logo }}" alt=""></td>@endif
        <td class="brand display">{{ $brandName }}</td>
    </tr></table>
    @if ($tagline)<div class="tagline">{{ $tagline }}</div>@endif
</div>
<div class="content">
    <div class="title display">Certificate of Membership</div>
    <div class="rule"><img src="{{ $rule }}" alt="" style="width: 110mm; height: 4mm; margin: 0 auto;"></div>
    <div class="label">This is to certify that</div>
    <div class="name display">@foreach ($nameLines as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</div>
    <div class="id">{{ $idLabel }}&nbsp; {{ $memberId }}</div>
    <div class="body">{!! $body !!}</div>
</div>
<div class="proof">
    <img src="{{ $qr }}" alt="QR code linking to the verification page">
    <div>Scan to verify</div>
    <div class="code">{{ $certificateId }}</div>
</div>
@if ($seal)<div class="seal"><img src="{{ $seal }}" alt=""></div>@endif
<div class="signature">
    @if ($signerName !== '')
        <div class="who display">{{ $signerName }}</div>
        <div class="role">{{ $signerTitle ?: 'Authorized signatory' }}</div>
    @endif
    <div class="issued">Issued {{ $issued }}</div>
</div>
<div class="contact">
    @foreach (array_filter([$formalName, $website, $contact]) as $line)@if (! $loop->first)<span class="dot">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif{{ $line }}@endforeach
</div>
<div class="footrule"></div>
<div class="disclaimer">{{ $disclaimer }}</div>
</body>
</html>
