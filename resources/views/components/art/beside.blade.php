@props(['name'])
{{-- A page header with its picture. On small screens the picture is left out, so the results stay near the top. --}}
<div {{ $attributes->class('flex items-center justify-between gap-10') }}>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
    <x-art.picture :name="$name" class="hidden h-auto w-64 shrink-0 lg:block xl:w-72" />
</div>
