@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'help' => null, 'autocomplete' => null])
@php $id = 'f-'.str_replace(['[', ']', '.'], '-', $name); $error = $errors->first($name); @endphp
<div {{ $attributes->merge(['class' => 'space-y-1']) }}>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink">{{ $label }}@if($required)<span class="text-bad" aria-hidden="true"> *</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="4" @required($required) @if($error) aria-invalid="true" aria-describedby="{{ $id }}-err" @endif
            class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">{{ old($name, $value) }}</textarea>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @required($required)
            @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif @if($error) aria-invalid="true" aria-describedby="{{ $id }}-err" @endif
            class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
    @endif
    @if ($help)<p class="text-xs text-ink-subtle">{{ $help }}</p>@endif
    @if ($error)<p id="{{ $id }}-err" class="text-sm text-bad">{{ $error }}</p>@endif
</div>
