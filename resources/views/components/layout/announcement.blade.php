{{-- Set in Admin → Settings. Plain text; the same one as Announcement.vue. --}}
@if ($announcement = settings()->announcement())
    <aside aria-label="Announcement" class="border-b border-line bg-sage-tint text-ink">
        <p class="container-page py-3 text-sm break-words">{{ $announcement['text'] }}@if ($announcement['url']) <a href="{{ $announcement['url'] }}" class="font-semibold text-brand underline">{{ $announcement['link'] }}</a>@endif</p>
    </aside>
@endif
