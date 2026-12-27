{{-- Under the sign-in and password forms, so nobody has to look for the way in. --}}
<p {{ $attributes->class('text-center text-sm') }}>
    @if (settings('registration.open'))
        New here? <a href="{{ route('register') }}" class="font-semibold text-brand underline">Create a free account</a>
    @else
        <span class="text-ink-muted">New here? Sign-ups are closed at the moment.</span> <a href="{{ url('/membership') }}" class="text-brand underline">How membership works</a>
    @endif
</p>
