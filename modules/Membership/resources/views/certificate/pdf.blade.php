<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $brandName }} membership certificate {{ $certificateId }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #1a1a1a; font-size: 11pt; }
    .frame { position: absolute; top: 14mm; left: 14mm; right: 14mm; bottom: 14mm; border: 2.5pt solid {{ $primary }}; padding: 12mm 16mm; }
    .inner { position: absolute; top: 17mm; left: 17mm; right: 17mm; bottom: 17mm; border: 0.75pt solid {{ $accent }}; }
    .header { text-align: center; }
    .logo { max-height: 18mm; max-width: 70mm; }
    .brand { font-size: 15pt; font-weight: bold; color: {{ $primary }}; letter-spacing: 0.5pt; margin-top: 2mm; }
    .title { font-size: 24pt; margin: 6mm 0 1mm; color: {{ $primary }}; }
    .label { font-size: 9pt; text-transform: uppercase; letter-spacing: 1pt; color: #555; }
    .name { font-size: 22pt; font-weight: bold; margin: 3mm 0 2mm; }
    .body { margin: 4mm 18mm 0; text-align: center; line-height: 1.45; }
    table.meta { position: absolute; left: 28mm; top: 122mm; border-collapse: collapse; font-size: 9.5pt; }
    table.meta td { padding: 0.8mm 4mm 0.8mm 0; vertical-align: top; }
    table.meta td.k { color: #555; }
    .qr { position: absolute; right: 28mm; top: 120mm; width: 36mm; text-align: center; font-size: 7pt; color: #555; }
    .qr img { width: 34mm; height: 34mm; }
    .disclaimer { position: absolute; left: 28mm; right: 28mm; top: 170mm; font-size: 7.5pt; color: #444; line-height: 1.35; border-top: 0.5pt solid #bbb; padding-top: 2mm; }
</style>
</head>
<body>
<div class="frame"></div>
<div class="inner"></div>
<div style="position:absolute; top:24mm; left:26mm; right:26mm;">
    <div class="header">
        @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
        <div class="brand">{{ $brandName }}</div>
        <div class="title">Certificate of Membership</div>
        <div class="label">{{ $holderLabel }}</div>
        <div class="name">{{ $name }}</div>
    </div>
    <div class="body">{!! nl2br(e($body)) !!}</div>
</div>
<table class="meta">
    <tr><td class="k">{{ $idLabel }}</td><td><strong>{{ $memberId }}</strong></td></tr>
    <tr><td class="k">Category</td><td>{{ $category }}</td></tr>
    <tr><td class="k">Issued</td><td>{{ $issued }}</td></tr>
    <tr><td class="k">Status at issue</td><td>{{ $statusAtIssue }} (check the live status online)</td></tr>
    <tr><td class="k">Certificate ID</td><td>{{ $certificateId }}</td></tr>
    <tr><td class="k">Verify</td><td>{{ $verifyUrl }}</td></tr>
</table>
<div class="qr"><img src="{{ $qr }}" alt="QR code linking to the verification page"><br>Scan to verify</div>
<div class="disclaimer">{{ $disclaimer }}</div>
</body>
</html>
