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
        <text x="240" y="164" font-size="29" font-weight="600" font-family="var(--font-serif)" fill="var(--color-ink)">Sample Member</text>
    </g>
    <g fill="var(--color-ink-muted)" font-size="9" text-anchor="middle">
        <text x="240" y="181" fill="var(--color-ink)">is a registered member of {{ brand('name') }} in the category of <tspan font-weight="500">Researcher</tspan>,</text>
        <text x="240" y="193" fill="var(--color-ink)">and part of its worldwide community of scholars.</text>
        <text x="66" y="286">Scan to verify</text>
    </g>
    <g transform="translate(36 213) scale({{ round(60 / $qr['size'], 4) }})"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></g>
    <path d="M107 210v80" stroke="var(--color-accent)" stroke-width=".75"/>
    <g fill="var(--color-ink-muted)" font-size="7.5">
        <text x="117" y="220">{{ id_label() }}</text><text x="117" y="243">Issued</text><text x="117" y="266">Verification code</text>
    </g>
    <g fill="var(--color-ink)" font-size="9">
        <text x="117" y="230" font-weight="700" font-family="var(--font-mono)">SAM-PLE-000</text>
        <text x="117" y="253">{{ now()->format('j F Y') }}</text>
        <text x="117" y="276" font-size="7.5" font-family="var(--font-mono)">SAMP-LE00-0000-0000</text>
    </g>
    <image href="{{ settings()->assetUrl('certificate_seal') }}" x="352" y="210" width="78" height="78"/>
    <g transform="translate(216 237)"><rect width="74" height="24" rx="12" fill="var(--color-brand)"/><text x="37" y="16.5" font-size="11" font-weight="700" letter-spacing="1" text-anchor="middle" fill="#fff">SAMPLE</text></g>
    @if ($numbered)
        <g font-size="11.5" font-weight="700" text-anchor="middle">
            @foreach ([[107, 219], [90, 181], [107, 265], [36, 213]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="8" fill="var(--color-brand)" stroke="var(--color-paper)" stroke-width="1.5"/><text x="{{ $x }}" y="{{ $y + 4 }}" fill="#fff">{{ $i + 1 }}</text>
            @endforeach
        </g>
    @endif
</svg>
