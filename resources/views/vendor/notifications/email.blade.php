<x-mail::message>
@isset($banner)
<img src="{{ $banner }}" width="520" alt="" style="display: block; width: 100%; max-width: 520px; height: auto; margin: 0 auto 24px;">

@endisset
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

{{-- What the reader gets, with an icon each. The words are enough when pictures are blocked. --}}
@isset($perks)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 16px;">
@foreach ($perks as [$icon, $heading, $text])
<tr><td width="60" valign="top" style="padding: 8px 0;"><img src="{{ asset("images/mail/{$icon}.png") }}" width="44" height="44" alt="" style="display: block;"></td>
<td valign="middle" style="padding: 8px 0; line-height: 1.5;"><strong>{{ $heading }}</strong><br>
{{ $text }}</td></tr>
@endforeach
</table>

{{ \Modules\Notifications\Support\MailText::plain($perksNote) }}

@endisset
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
