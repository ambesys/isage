{{-- Main column (2/3) and a sidebar (1/3) with useful content; one column on phones. --}}
<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="min-w-0">{{ $slot }}</div>
    <aside class="min-w-0 space-y-5 lg:sticky lg:top-22">{{ $aside }}</aside>
</div>
