<footer class="bar-dark bg-brand text-white">
    <div class="container-page grid gap-10 py-12 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <x-brand.logo size="sm" variant="dark" />
            <p class="mt-3 text-white/85">{{ brand('tagline') }}</p>
            @if (filled(brand('formal_name')))
                <p class="mt-3 text-white/85">{{ brand('formal_name') }}</p>
            @endif
            @if (filled(brand('footer_text')))
                <p class="mt-3 whitespace-pre-line text-white/85">{{ brand('footer_text') }}</p>
            @endif
            @if ($social = array_filter(settings()->group('social')))
                <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-2" aria-label="Social media">
                    @foreach ($social as $network => $url)
                        <li><a href="{{ $url }}" rel="me noopener" class="text-white/85 hover:text-white hover:underline">{{ settings()->definitions()['social.'.$network]['label'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if ($directories = array_filter([...(isset(\Modules\Platform\Services\Navigation::lists('members')['/members']) ? ['Members' => '/members'] : ['Researchers' => '/researchers', 'Educators' => '/educators']), 'Organizations' => '/organizations', 'Journals' => '/journals', 'Publications' => '/publications', 'Free tools' => '/tools'], page_exists(...)))
            <nav aria-label="Explore">
                <p class="eyebrow text-white/70">Explore</p>
                <ul class="mt-3 space-y-2">
                    @foreach ($directories as $text => $href)
                        <li><a href="{{ url($href) }}" class="text-white/85 hover:text-white hover:underline">{{ $text }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
        <nav aria-label="Membership">
            <p class="eyebrow text-white/70">Membership</p>
            <ul class="mt-3 space-y-2">
                <li><a href="{{ url('/membership') }}" class="text-white/85 hover:text-white hover:underline">How membership works</a></li>
                <li><a href="{{ url('/verification-policy') }}" class="text-white/85 hover:text-white hover:underline">How we verify</a></li>
                <li><a href="{{ url('/independent-scholars') }}" class="text-white/85 hover:text-white hover:underline">Independent scholars</a></li>
                <li><a href="{{ url('/verify') }}" class="text-white/85 hover:text-white hover:underline">Verify a certificate</a></li>
            </ul>
        </nav>
        <nav aria-label="Policies">
            <p class="eyebrow text-white/70">About</p>
            <ul class="mt-3 space-y-2">
                <li><a href="{{ url('/help') }}" class="text-white/85 hover:text-white hover:underline">Help</a></li>
                <li><a href="{{ url('/contact') }}" class="text-white/85 hover:text-white hover:underline">Contact</a></li>
                <li><a href="{{ url('/about') }}" class="text-white/85 hover:text-white hover:underline">About</a></li>
                <li><a href="{{ url('/get-involved') }}" class="text-white/85 hover:text-white hover:underline">Get involved</a></li>
                <li><a href="{{ url('/partners') }}" class="text-white/85 hover:text-white hover:underline">Partner journals</a></li>
                <li><a href="{{ url('/leadership') }}" class="text-white/85 hover:text-white hover:underline">Leadership</a></li>
                <li><a href="{{ url('/conflict-of-interest') }}" class="text-white/85 hover:text-white hover:underline">Conflict of interest</a></li>
                <li><a href="{{ url('/privacy') }}" class="text-white/85 hover:text-white hover:underline">Privacy</a></li>
                <li><a href="{{ url('/terms') }}" class="text-white/85 hover:text-white hover:underline">Terms</a></li>
                <li><a href="{{ url('/cookies') }}" class="text-white/85 hover:text-white hover:underline">Cookies</a></li>
                <li><a href="{{ url('/community-guidelines') }}" class="text-white/85 hover:text-white hover:underline">Code of conduct</a></li>
                <li><a href="{{ url('/reports-and-takedowns') }}" class="text-white/85 hover:text-white hover:underline">Reports and takedowns</a></li>
                <li><a href="{{ url('/accessibility') }}" class="text-white/85 hover:text-white hover:underline">Accessibility</a></li>
                <li><a href="{{ url('/credits') }}" class="text-white/85 hover:text-white hover:underline">Data sources &amp; credits</a></li>
                <li><a href="mailto:{{ settings('contact.public_email') }}" class="text-white/85 hover:text-white hover:underline">{{ settings('contact.public_email') }}</a></li>
            </ul>
        </nav>
    </div>
    <div class="border-t border-white/20">
        <p class="container-page py-4 text-xs text-white/70">
            © {{ now()->year }} {{ brand('name') }}. Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.
        </p>
    </div>
</footer>
