{{-- Sample only: the name is a placeholder and neither ID passes the ID check. Original artwork. --}}
{{-- live: resources/js/join.js writes the visitor's own name and role into it. Nothing is sent. --}}
@props(['numbered' => false, 'live' => false])
@php($qr = \Modules\Platform\Support\SampleQr::make(url('/verify')))
<svg {{ $attributes }} viewBox="0 0 480 340" role="img" aria-label="Sample membership certificate showing a name, {{ id_label() }}, verification code, QR code and seal" font-family="var(--font-sans)">
    <rect width="480" height="340" rx="6" fill="#fff" stroke="var(--color-line)"/>
    <rect x="18" y="18" width="444" height="304" fill="var(--color-certificate)" stroke="var(--color-brand)" stroke-width="8"/><rect x="23" y="23" width="434" height="294" fill="none" stroke="var(--color-accent)" stroke-width="2.5"/>
    @php($left = 240 - (38 + mb_strlen((string) brand('name')) * 11.5) / 2)
    <image href="{{ settings()->assetUrl('logo_light') }}" x="{{ $left }}" y="30" width="26" height="26"/>
    <text x="{{ $left + 36 }}" y="50" font-size="24" font-weight="700" font-family="var(--font-serif)" fill="var(--color-brand)">{{ brand('name') }}</text>
    <text x="240" y="67" text-anchor="middle" font-size="9.5" font-style="italic" font-family="var(--font-serif)" fill="#7d6426">{{ brand('tagline') }}</text>
    <g text-anchor="middle">
        <text x="240" y="93" font-size="24" font-weight="600" font-family="var(--font-serif)" fill="var(--color-brand)">Certificate of Membership</text>
        <path d="M180 103h54m12 0h54" stroke="var(--color-accent)"/><path d="m240 99 5 4-5 4-5-4Z" fill="var(--color-accent)"/>
        <text x="240" y="119" font-size="8" letter-spacing="1.5" fill="#7d6426">THIS IS TO CERTIFY THAT</text>
        <text x="240" y="146" font-size="27" font-weight="600" font-family="var(--font-serif)" fill="var(--color-ink)" @if ($live) data-certificate-name @endif>{{ $live ? 'Your name' : 'Sample Member' }}</text>
    </g>
    <g fill="var(--color-ink-muted)" font-size="9" text-anchor="middle">
        <text x="240" y="164" fill="var(--color-ink)">is a registered member of {{ brand('name') }} in the category</text>
        <text x="240" y="178" font-size="12" font-weight="600" fill="var(--color-ink)" @if ($live) data-certificate-role @endif>{{ $live ? 'Your main role' : 'Researcher' }}</text>
        <text x="240" y="190" fill="var(--color-ink)">and part of its worldwide community of scholars.</text>
        <text x="240" y="205" font-size="7.5" letter-spacing="1">{{ id_label() }} {{ $live ? 'issued when you confirm your e-mail' : 'SAM-PLE-000' }}@unless ($live) &#160;·&#160; Issued {{ now()->format('j F Y') }}@endunless</text>
        <text x="122" y="288" font-size="8">Scan to verify</text>
        <text x="122" y="299" font-size="7" font-family="var(--font-mono)" fill="var(--color-ink)">SAMP-LE00-0000-0000</text>
    </g>
    <g transform="translate(93 221) scale({{ round(58 / $qr['size'], 4) }})"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></g>
    <image href="{{ settings()->assetUrl('certificate_seal') }}" x="203" y="222" width="74" height="74"/>
    <g transform="translate(321 247)"><rect width="74" height="24" rx="12" fill="var(--color-brand)"/><text x="37" y="16.5" font-size="11" font-weight="700" letter-spacing="1" text-anchor="middle" fill="#fff">SAMPLE</text></g>
    @if ($numbered)
        <g font-size="11.5" font-weight="700" text-anchor="middle">
            @foreach ([[106, 202], [194, 174], [70, 296], [93, 221]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="8" fill="var(--color-brand)" stroke="var(--color-paper)" stroke-width="1.5"/><text x="{{ $x }}" y="{{ $y + 4 }}" fill="#fff">{{ $i + 1 }}</text>
            @endforeach
        </g>
    @endif
</svg>
