{{-- For the member on their own profile: opens the form of one part over the page (resources/js/profileEdit.js).
     Without JavaScript, and for publications, it leads to the page where that part is edited. --}}
@props(['part', 'label', 'add' => false])
@php($panel = in_array($part, \Modules\Profiles\Support\ProfileSections::panels(), true))
<a href="{{ url(\Modules\Profiles\Support\ProfileSections::editUrl($part)) }}" @if ($panel) data-edit-part="{{ route('app.profile.panel', ['section' => $part] + ($add ? ['add' => $part] : [])) }}" @endif
    {{ $attributes->merge(['class' => 'inline-flex size-9 shrink-0 items-center justify-center rounded-full text-secondary transition-colors hover:bg-sage-tint hover:text-brand']) }}>@if ($slot->isEmpty())<x-icon :name="$add ? 'plus' : 'pencil'" class="size-5!" /><span class="sr-only">{{ $add ? 'Add to' : 'Edit' }} {{ $label }}</span>@else{{ $slot }}@endif</a>
