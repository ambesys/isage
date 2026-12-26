{{-- $connect comes from the Networking module, only for signed-in members. --}}
@props(['connect'])
@switch($connect['state'])
    @case('ask')<a href="{{ route('app.network.connect', $connect['username']) }}" class="btn-secondary" aria-label="Connect with {{ $connect['name'] }}">Connect</a>@break
    @case('answer')<a href="{{ route('app.network.connections') }}" class="btn-primary">Answer request</a>@break
    @case('waiting')<a href="{{ route('app.network.connections') }}" class="btn-secondary">Request sent</a>@break
    @case('connected')<a href="{{ route('app.network.connections') }}" class="mark-ok self-center">Connected</a>@break
@endswitch
