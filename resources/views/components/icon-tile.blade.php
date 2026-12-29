{{-- A small square with an icon, or with letters where there is no open-licence icon. Decoration: the name is always next to it. --}}
@props(['name' => null, 'letters' => null])
<span aria-hidden="true" {{ $attributes->merge(['class' => 'pop flex size-9 shrink-0 items-center justify-center rounded-md bg-sage-tint text-brand']) }}>
    @if ($name)<x-icon :name="$name" class="size-5!" />@else<span class="font-serif text-sm font-semibold">{{ $letters }}</span>@endif
</span>
