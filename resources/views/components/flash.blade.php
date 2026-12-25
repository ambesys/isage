@foreach (['success' => 'border-ok text-ok', 'warning' => 'border-warn text-warn', 'error' => 'border-bad text-bad', 'status' => 'border-ok text-ok'] as $key => $classes)
    @if (session($key))
        <div role="status" class="mb-6 rounded-md border-l-4 bg-paper-alt px-4 py-3 text-sm {{ $classes }}">
            {{ match (session($key)) {
                'verification-link-sent' => 'A new verification link has been sent to your e-mail address.',
                'two-factor-authentication-enabled' => 'Two-factor authentication enabled.',
                default => session($key),
            } }}
        </div>
    @endif
@endforeach
