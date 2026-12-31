{{-- One link to another site, in a list: icon, name and a short line below. The same on profiles and organization pages. --}}
@props(['title', 'url' => null, 'name' => null, 'letters' => null, 'image' => null, 'meta' => null, 'rel' => 'nofollow ugc noopener', 'label' => null, 'badges' => []])
<li class="relative -mx-2 flex min-h-11 items-center gap-3 rounded-md p-2 transition-colors @if ($url) hover:bg-paper-alt @endif">
    @if ($image)
        {{-- Official icons are shown as they are: no colour, no motion. --}}
        <span class="flex size-9 shrink-0 items-center justify-center rounded-md border border-line bg-white"><img src="{{ asset($image) }}" alt="" width="24" height="24" class="size-6 object-contain"></span>
    @else
        <x-icon-tile :name="$name" :letters="$letters" />
    @endif
    <div class="min-w-0 flex-1 break-words">
        @if ($url)<a href="{{ $url }}" rel="{{ $rel }}" target="_blank" @if ($label) aria-label="{{ $label }}" @endif class="font-semibold text-brand after:absolute after:inset-0 hover:underline">{{ $title }}</a>@else{{ $title }}@endif
        @if ($meta || $badges)<div class="flex items-center gap-1 text-xs text-ink-subtle">{{ $meta }}@if ($badges)<x-checked :badges="$badges" />@endif</div>@endif
    </div>
    @if ($url)<x-icon name="external-link" class="size-4! shrink-0 text-ink-subtle" />@endif
</li>
