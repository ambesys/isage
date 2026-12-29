@props(['badges'])
{{-- One check mark for an item. What was checked shows on hover, tap and keyboard focus. The "What has been checked" box lists the same, always visible.
     The note starts at the left of the nearest "relative" parent, so it never runs off a phone. --}}
<span class="group inline-block align-middle">
    <button type="button" class="-my-1 block cursor-help rounded-full p-1" aria-label="Checked: {{ implode('. ', $badges) }}">
        <span class="flex size-5 items-center justify-center rounded-full bg-ok text-white"><x-icon name="check" class="size-3.5" /></span>
    </button>
    <span aria-hidden="true" class="invisible absolute top-full left-0 z-20 max-w-full pt-1 opacity-0 transition-opacity group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
        <span class="block rounded-md bg-brand px-3 py-2 text-left font-sans text-xs font-normal text-white shadow-lg">@foreach ($badges as $badge)<span class="block">{{ $badge }}</span>@endforeach</span>
    </span>
</span>
