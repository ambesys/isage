{{-- Sample only: the name is a placeholder and neither ID passes the ID check. Original artwork. --}}
@props(['numbered' => false])
@php($qr = \Modules\Platform\Support\SampleQr::make(url('/verify')))
<svg {{ $attributes }} viewBox="0 0 480 340" role="img" aria-label="Sample membership certificate showing a name, {{ id_label() }}, certificate ID and QR code" font-family="var(--font-sans)">
    <rect width="480" height="340" rx="6" fill="var(--color-paper-alt)" stroke="var(--color-line)"/>
    <rect x="14" y="14" width="452" height="312" fill="none" stroke="var(--color-brand)" stroke-width="2.5"/>
    <rect x="20" y="20" width="440" height="300" fill="none" stroke="var(--color-accent)" stroke-width=".75"/>
    <g text-anchor="middle">
        <text x="240" y="54" font-size="14" font-weight="700" fill="var(--color-brand)">{{ brand('name') }}</text>
        <text x="240" y="88" font-size="24" font-family="var(--font-serif)" fill="var(--color-brand)">Certificate of Membership</text>
        <text x="240" y="112" font-size="9" letter-spacing="1" fill="var(--color-ink-muted)">THIS CERTIFIES THE MEMBERSHIP OF</text>
        <text x="240" y="144" font-size="23" font-weight="700" fill="var(--color-ink)">Sample Member</text>
    </g>
    <path d="M150 158h180" stroke="var(--color-line)"/>
    <g font-size="11" fill="var(--color-ink-muted)">
        <text x="44" y="200">{{ id_label() }}</text><text x="44" y="224">Category</text><text x="44" y="248">Certificate ID</text>
    </g>
    <g font-size="11" fill="var(--color-ink)">
        <text x="130" y="200" font-weight="700" font-family="var(--font-mono)">SAM-PLE-000</text>
        <text x="130" y="224">Researcher</text>
        <text x="130" y="248" font-family="var(--font-mono)">SAMP-LE00-0000-0000</text>
    </g>
    <g transform="translate(346 180) scale({{ round(84 / $qr['size'], 4) }})"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></g>
    <text x="388" y="279" font-size="9" text-anchor="middle" fill="var(--color-ink-muted)">Scan to verify</text>
    <g transform="translate(44 272)"><rect width="74" height="24" rx="12" fill="var(--color-accent)"/><text x="37" y="16.5" font-size="11" font-weight="700" letter-spacing="1" text-anchor="middle" fill="var(--color-brand)">SAMPLE</text></g>
    @if ($numbered)
        <g font-size="13" font-weight="700" text-anchor="middle">
            @foreach ([[32, 196], [32, 220], [32, 244], [444, 222]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="9" fill="var(--color-brand)"/><text x="{{ $x }}" y="{{ $y + 4.5 }}" fill="#fff">{{ $i + 1 }}</text>
            @endforeach
        </g>
    @endif
</svg>
