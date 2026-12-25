<footer class="mt-24 border-t border-line bg-paper-alt">
    <div class="container-page grid gap-10 py-12 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <x-brand.logo size="sm" />
            <p class="mt-3 text-ink-muted">{{ brand('tagline') }}</p>
            @if (filled(brand('footer_text')))
                <p class="mt-3 whitespace-pre-line text-ink-muted">{{ brand('footer_text') }}</p>
            @endif
            @if ($social = array_filter(settings()->group('social')))
                <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-2" aria-label="Social media">
                    @foreach ($social as $network => $url)
                        <li><a href="{{ $url }}" rel="me noopener" class="text-ink-muted hover:text-ink">{{ settings()->definitions()['social.'.$network]['label'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if ($directories = array_filter(['Researchers' => '/researchers', 'Educators' => '/educators', 'Institutions' => '/institutions', 'Journals' => '/journals', 'Publications' => '/publications'], page_exists(...)))
            <nav aria-label="Directories">
                <p class="eyebrow">Explore</p>
                <ul class="mt-3 space-y-2">
                    @foreach ($directories as $text => $href)
                        <li><a href="{{ url($href) }}" class="text-ink-muted hover:text-ink">{{ $text }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
        <nav aria-label="Membership">
            <p class="eyebrow">Membership</p>
            <ul class="mt-3 space-y-2">
                <li><a href="{{ url('/membership') }}" class="text-ink-muted hover:text-ink">How membership works</a></li>
                <li><a href="{{ url('/verification-policy') }}" class="text-ink-muted hover:text-ink">How we verify</a></li>
                <li><a href="{{ url('/verify') }}" class="text-ink-muted hover:text-ink">Verify a certificate</a></li>
            </ul>
        </nav>
        <nav aria-label="Policies">
            <p class="eyebrow">About</p>
            <ul class="mt-3 space-y-2">
                <li><a href="{{ url('/about') }}" class="text-ink-muted hover:text-ink">About &amp; governance</a></li>
                <li><a href="{{ url('/privacy') }}" class="text-ink-muted hover:text-ink">Privacy</a></li>
                <li><a href="{{ url('/terms') }}" class="text-ink-muted hover:text-ink">Terms</a></li>
                <li><a href="{{ url('/community-guidelines') }}" class="text-ink-muted hover:text-ink">Community guidelines</a></li>
                <li><a href="{{ url('/credits') }}" class="text-ink-muted hover:text-ink">Data sources &amp; credits</a></li>
                <li><a href="mailto:{{ settings('contact.public_email') }}" class="text-ink-muted hover:text-ink">{{ settings('contact.public_email') }}</a></li>
            </ul>
        </nav>
    </div>
    <div class="border-t border-line">
        <p class="container-page py-4 text-xs text-ink-subtle">
            © {{ now()->year }} {{ brand('name') }}. Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.
        </p>
    </div>
</footer>
