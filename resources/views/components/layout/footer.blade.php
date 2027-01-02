<footer class="bar-dark bg-brand text-white">
    <div class="container-page grid grid-cols-2 gap-x-6 gap-y-10 py-12 text-sm lg:grid-cols-[1.6fr_repeat(4,minmax(0,1fr))]">
        <div class="col-span-2 lg:col-span-1">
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
        @foreach ([
            'Membership' => ['How membership works' => '/membership', 'Independent scholars' => '/independent-scholars', 'Partner journals' => '/partners', 'Get involved' => '/get-involved'],
            'Trust' => ['Verify a certificate' => '/verify', 'How we verify' => '/verification-policy', 'Code of conduct' => '/community-guidelines', 'Conflict of interest' => '/conflict-of-interest', 'Reports and takedowns' => '/reports-and-takedowns'],
            'About' => ['About' => '/about', 'Blog' => '/blog', 'Leadership' => '/leadership', 'Help' => '/help', 'Contact' => '/contact'],
        ] as $group => $links)
            <nav aria-label="{{ $group }}">
                <p class="eyebrow text-white/70">{{ $group }}</p>
                <ul class="mt-3 space-y-2">
                    @foreach ($links as $text => $href)
                        <li><a href="{{ url($href) }}" class="text-white/85 hover:text-white hover:underline">{{ $text }}</a></li>
                    @endforeach
                    @if ($group === 'About')<li><a href="mailto:{{ settings('contact.public_email') }}" class="break-words text-white/85 hover:text-white hover:underline">{{ settings('contact.public_email') }}</a></li>@endif
                </ul>
            </nav>
        @endforeach
    </div>
    <div class="border-t border-white/20">
        <nav aria-label="Policies" class="container-page pt-4 text-xs">
            <ul class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach (['Privacy' => '/privacy', 'Terms' => '/terms', 'Cookies' => '/cookies', 'Accessibility' => '/accessibility', 'Data sources & credits' => '/credits'] as $text => $href)
                    <li><a href="{{ url($href) }}" class="text-white/85 hover:text-white hover:underline">{{ $text }}</a></li>
                @endforeach
            </ul>
        </nav>
        <p class="container-page py-4 text-xs text-white/70">
            © {{ now()->year }} {{ brand('name') }}. Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.
        </p>
    </div>
</footer>
