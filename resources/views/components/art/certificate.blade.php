{{-- Sample only: the name is a placeholder and neither ID passes the ID check. Original artwork. --}}
@props(['numbered' => false])
@php($qr = \Modules\Platform\Support\SampleQr::make(url('/verify')))
<svg {{ $attributes }} viewBox="0 0 480 340" role="img" aria-label="Sample membership certificate showing a name, {{ id_label() }}, verification code, QR code, seal and signature line" font-family="var(--font-sans)">
    <rect width="480" height="340" rx="6" fill="var(--color-paper-alt)" stroke="var(--color-line)"/>
    <rect x="6.5" y="6.5" width="467" height="327" fill="none" stroke="var(--color-brand)" stroke-width="13"/><rect x="14.5" y="14.5" width="451" height="311" fill="none" stroke="var(--color-accent)" stroke-width="3"/>
    @php($left = 240 - (38 + mb_strlen((string) brand('name')) * 9.5) / 2)
    <image href="{{ settings()->assetUrl('logo_light') }}" x="{{ $left }}" y="33" width="28" height="28"/>
    <text x="{{ $left + 36 }}" y="53" font-size="20" font-weight="600" font-family="var(--font-serif)" fill="var(--color-brand)">{{ brand('name') }}</text>
    <text x="240" y="74" text-anchor="middle" font-size="9.5" font-style="italic" font-family="var(--font-serif)" fill="var(--color-ink-muted)">{{ brand('tagline') }}</text>
    <g text-anchor="middle">
        <text x="240" y="103" font-size="24" font-weight="600" font-family="var(--font-serif)" fill="var(--color-brand)">Certificate of Membership</text>
        <path d="M180 114h54m12 0h54" stroke="var(--color-accent)"/><path d="m240 110 5 4-5 4-5-4Z" fill="var(--color-accent)"/>
        <text x="240" y="132" font-size="9" letter-spacing="1" fill="var(--color-ink-muted)">MEMBER</text>
        <text x="240" y="161" font-size="24" font-weight="600" font-family="var(--font-serif)" fill="var(--color-ink)">Sample Member</text>
    </g>
    <g transform="translate(40 196) scale({{ round(84 / $qr['size'], 4) }})"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></g>
    <text x="82" y="294" font-size="9" text-anchor="middle" fill="var(--color-ink-muted)">Scan to verify</text>
    <path d="M142 196v98" stroke="var(--color-accent)" stroke-width=".75"/>
    <g font-size="11" fill="var(--color-ink-muted)">
        <text x="158" y="208">{{ id_label() }}</text><text x="158" y="230">Category</text><text x="158" y="252">Verification code</text>
    </g>
    <g font-size="11" fill="var(--color-ink)">
        <text x="232" y="208" font-weight="700" font-family="var(--font-mono)">SAM-PLE-000</text>
        <text x="232" y="230">Researcher</text>
        <text x="232" y="252" font-size="10" font-family="var(--font-mono)">SAMP-LE00-0000-0000</text>
    </g>
    <g transform="translate(158 268)"><rect width="74" height="24" rx="12" fill="var(--color-brand)"/><text x="37" y="16.5" font-size="11" font-weight="700" letter-spacing="1" text-anchor="middle" fill="#fff">SAMPLE</text></g>
    <image href="{{ settings()->assetUrl('certificate_seal') }}" x="356" y="200" width="86" height="86"/>
    @if ($numbered)
        <g font-size="13" font-weight="700" text-anchor="middle">
            @foreach ([[142, 204], [142, 226], [142, 248], [40, 196]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="9" fill="var(--color-brand)" stroke="var(--color-paper)" stroke-width="1.5"/><text x="{{ $x }}" y="{{ $y + 4.5 }}" fill="#fff">{{ $i + 1 }}</text>
            @endforeach
        </g>
    @endif
</svg>
