<x-mail::message>
{{-- Greeting --}}
@if (! empty($greeting))
# {{ \Modules\Notifications\Support\MailText::plain($greeting) }}
@else
@if ($level === 'error')
# @lang('Whoops!')
@else
# @lang('Hello!')
@endif
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ \Modules\Notifications\Support\MailText::plain($line) }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ \Modules\Notifications\Support\MailText::plain($actionText) }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ \Modules\Notifications\Support\MailText::plain($line) }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ \Modules\Notifications\Support\MailText::plain($salutation) }}
@else
@lang('Regards,')<br>
{{ brand('name') }}
@endif

{{-- Only in invitations: people without an account have no settings page --}}
@isset($stopUrl)

@isset($whyUrl)[Why am I getting this?]({{ $whyUrl }}) · @endisset[Stop invitations]({{ $stopUrl }})
@endisset

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => \Modules\Notifications\Support\MailText::plain($actionText),
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
