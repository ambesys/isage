{{-- A plain letter on purpose: no pictures and no button, so that it does not look like an advertisement. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $subject }}</title></head>
<body style="margin: 0; padding: 16px; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.6; color: #222222;">
<div style="max-width: 600px;">
@foreach ($introLines as $line)
<p style="margin: 0 0 16px;">{{ $line }}</p>
@endforeach
<p style="margin: 0 0 16px;"><a href="{{ $actionUrl }}" style="color: #18284a;">{{ $actionText }}</a></p>
@foreach ($outroLines as $line)
<p style="margin: 0 0 16px;">{{ $line }}</p>
@endforeach
<p style="margin: 0 0 24px;">Kind regards,<br>{{ brand('name') }}<br>{{ $address }}</p>
<p style="margin: 0; font-size: 13px; color: #555555;"><a href="{{ $whyUrl }}" style="color: #555555;">Why am I getting this?</a> · <a href="{{ $stopUrl }}" style="color: #555555;">Stop invitations</a></p>
</div>
</body>
</html>
