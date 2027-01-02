@extends('layouts.auth', ['title' => 'Stop news'])
@section('heading', $done ? 'You will get no more news by e-mail' : 'Stop news by e-mail?')
@section('intro', $done ? 'Messages about your account still reach you. You can switch the news on again in your notification settings.' : 'Messages about your account, such as sign-in alerts, still reach you.')
@section('form')
    @if ($done)
        <p><a href="{{ url('/app/settings/notifications') }}" class="font-semibold text-brand underline">Notification settings</a></p>
    @else
        <form method="POST" action="{{ $action }}">
            <button type="submit" class="btn-primary px-6 py-2.5">Stop news</button>
        </form>
    @endif
@endsection
