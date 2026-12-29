@props(['text', 'href' => route('login.google')])
{{-- Colours, sizes and logo follow Google's branding guidelines. Do not restyle it with the brand colours. --}}
<a href="{{ $href }}" rel="nofollow" {{ $attributes->class('flex min-h-10 w-full items-center justify-center gap-2.5 rounded-[4px] border border-[#747775] bg-white px-3 py-2 text-sm font-medium leading-5 text-[#1f1f1f] no-underline hover:bg-[#f7f8f8]') }}>
    <img src="{{ asset('images/google/g.png') }}" alt="" width="20" height="20">{{ $text }}
</a>
