@foreach ($introLines as $line)
{!! $line !!}

@endforeach
{!! $actionText !!}:
{!! $actionUrl !!}

@foreach ($outroLines as $line)
{!! $line !!}

@endforeach
Kind regards,
{!! brand('name') !!}
{!! $address !!}

Why am I getting this? {!! $whyUrl !!}
Stop invitations: {!! $stopUrl !!}
