{{-- Sample only: the name is a placeholder and neither ID passes the ID check. Original artwork. --}}
@props(['numbered' => false])
@php($qr = \Modules\Platform\Support\SampleQr::make(url('/verify')))
<svg {{ $attributes }} viewBox="0 0 480 340" role="img" aria-label="Sample membership certificate showing a name, {{ id_label() }}, verification code, QR code and seal" font-family="var(--font-sans)">
    <rect width="480" height="340" rx="6" fill="#fff" stroke="var(--color-line)"/>
    <rect x="18" y="18" width="444" height="304" fill="var(--color-paper-alt)" stroke="var(--color-brand)" stroke-width="8"/><rect x="23" y="23" width="434" height="294" fill="none" stroke="var(--color-accent)" stroke-width="2.5"/>
    @php($left = 240 - (38 + mb_strlen((string) brand('name')) * 9.5) / 2)
    <image href="{{ settings()->assetUrl('logo_light') }}" x="{{ $left }}" y="33" width="28" height="28"/>
    <text x="{{ $left + 36 }}" y="53" font-size="20" font-weight="600" font-family="var(--font-serif)" fill="var(--color-brand)">{{ brand('name') }}</text>
    <text x="240" y="74" text-anchor="middle" font-size="9.5" font-style="italic" font-family="var(--font-serif)" fill="#7d6426">{{ brand('tagline') }}</text>
    <g text-anchor="middle">
        <text x="240" y="103" font-size="24" font-weight="600" font-family="var(--font-serif)" fill="var(--color-brand)">Certificate of Membership</text>
        <path d="M180 114h54m12 0h54" stroke="var(--color-accent)"/><path d="m240 110 5 4-5 4-5-4Z" fill="var(--color-accent)"/>
        <text x="240" y="133" font-size="8" letter-spacing="1.5" fill="#7d6426">THIS IS TO CERTIFY THAT</text>
        <text x="240" y="161" font-size="29" font-weight="600" font-family="var(--font-serif)" fill="var(--color-ink)">Sample Member</text>
    </g>
    <g fill="var(--color-ink-muted)" font-size="9" text-anchor="middle">
        <text x="240" y="177" font-size="8" letter-spacing="1">{{ id_label() }} &#160;SAM-PLE-000</text>
        <text x="240" y="192" fill="var(--color-ink)">is a registered member of {{ brand('name') }} in the category of <tspan font-weight="500">Researcher</tspan>,</text>
        <text x="240" y="204" fill="var(--color-ink)">and part of its worldwide community of scholars.</text>
        <text x="86" y="288" font-size="8">Scan to verify</text>
        <text x="86" y="299" font-size="7" font-family="var(--font-mono)" fill="var(--color-ink)">SAMP-LE00-0000-0000</text>
        <text x="394" y="276" font-size="8" fill="var(--color-ink)">Issued {{ now()->format('j F Y') }}</text>
    </g>
    <g transform="translate(57 221) scale({{ round(58 / $qr['size'], 4) }})"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></g>
    <image href="{{ settings()->assetUrl('certificate_seal') }}" x="201" y="219" width="78" height="78"/>
    <g transform="translate(357 236)"><rect width="74" height="24" rx="12" fill="var(--color-brand)"/><text x="37" y="16.5" font-size="11" font-weight="700" letter-spacing="1" text-anchor="middle" fill="#fff">SAMPLE</text></g>
    @if ($numbered)
        <g font-size="11.5" font-weight="700" text-anchor="middle">
            @foreach ([[166, 174], [90, 190], [34, 296], [57, 221]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="8" fill="var(--color-brand)" stroke="var(--color-paper)" stroke-width="1.5"/><text x="{{ $x }}" y="{{ $y + 4 }}" fill="#fff">{{ $i + 1 }}</text>
            @endforeach
        </g>
    @endif
</svg>
