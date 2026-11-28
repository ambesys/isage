@extends('layouts.public', ['title' => 'Membership verification', 'robots' => $robots])

@section('content')
    <div class="container-page max-w-2xl py-12">
        <p class="eyebrow">Membership verification</p>
        <h1 class="mt-1 break-all font-mono text-2xl font-semibold">{{ $result['number'] }}</h1>

        @if (! $result['found'])
            <div class="card mt-6" role="status">
                <p class="text-lg font-semibold">No membership found with this number</p>
                <p class="mt-2 text-sm text-ink-muted">Check the number for typing mistakes. Numbers look like {{ settings('membership.prefix') }}-RS-{{ date('Y') }}-000123.</p>
            </div>
        @else
            @php
                $tone = match ($result['status_code']) { 'valid' => 'text-ok border-ok', 'revoked' => 'text-bad border-bad', default => 'text-warn border-warn' };
            @endphp
            <div class="card mt-6 space-y-4" role="status">
                <p><span class="inline-flex rounded-full border px-3 py-1 text-sm font-semibold {{ $tone }}">{{ $result['status'] }}</span></p>

                @if ($result['certificate'] && $result['certificate']['replaced'])
                    <p class="text-sm text-warn">This certificate has been replaced by a newer one; the membership is {{ strtolower($result['status']) }}.</p>
                @elseif ($result['certificate'] && $result['certificate']['status'] === 'revoked')
                    <p class="text-sm text-bad">This certificate has been revoked.</p>
                @endif

                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[11rem_1fr]">
                    <dt class="text-ink-subtle">{{ $result['holder_type'] === 'organization' ? 'Organization' : 'Name' }}</dt>
                    <dd>@if ($result['name']){{ $result['name'] }}@else<span class="text-ink-muted">Name withheld by the member</span>@endif</dd>
                    <dt class="text-ink-subtle">Category</dt><dd>{{ $result['category'] }}</dd>
                    <dt class="text-ink-subtle">Member since</dt><dd>{{ $result['member_since'] ?? '—' }}</dd>
                    @if ($result['expires_at'])<dt class="text-ink-subtle">Expires</dt><dd>{{ $result['expires_at'] }}</dd>@endif
                    @if ($result['certificate'])
                        <dt class="text-ink-subtle">Certificate</dt><dd class="break-all font-mono text-xs">{{ $result['certificate']['id'] }} · issued {{ $result['certificate']['issued_at'] }} · {{ $result['certificate']['status'] }}</dd>
                    @endif
                    <dt class="text-ink-subtle">Checked</dt><dd>{{ \Illuminate\Support\Carbon::parse($result['checked_at'])->toDayDateTimeString() }} UTC</dd>
                </dl>
            </div>
        @endif

        <p class="mt-6"><a href="{{ route('verify.form') }}" class="text-brand underline">Check another number</a></p>
        @include('membership::verify._disclaimer')
    </div>
@endsection
