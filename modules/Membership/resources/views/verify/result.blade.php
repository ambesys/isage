@extends('layouts.public', ['title' => 'Verification result', 'robots' => $robots, 'tinted' => true])

@php($isCredential = $result['kind'] === 'credential')

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
        <div class="card sm:p-10">
        <p class="eyebrow normal-case">{{ $result['kind'] === null ? 'Verification' : ($isCredential ? 'Verification code' : id_label()) }}</p>
        <h1 class="mt-1 break-all font-mono text-2xl font-semibold">{{ $result['id_display'] }}</h1>

        @if (! $result['found'])
            <div class="mt-6 border-t border-line pt-6" role="status">
                <x-icon name="help-circle" class="mb-3 size-8 text-ink-subtle" />
                @switch($result['reason'])
                    @case('ror')
                        <p class="text-lg font-semibold">This looks like a ROR ID</p>
                        <p class="mt-2 text-sm text-ink-muted">ROR IDs identify research organizations and are not issued by {{ brand('name') }}. You can look it up at <a href="https://ror.org/{{ strtolower($result['id']) }}" rel="noopener nofollow" class="text-brand underline">ror.org</a>.</p>
                        @break
                    @case('orcid')
                        <p class="text-lg font-semibold">This looks like an ORCID iD</p>
                        <p class="mt-2 text-sm text-ink-muted">ORCID iDs identify researchers and are not issued by {{ brand('name') }}. You can look it up at <a href="https://orcid.org/" rel="noopener nofollow" class="text-brand underline">orcid.org</a>.</p>
                        @break
                    @case('issn')
                        <p class="text-lg font-semibold">This looks like an ISSN</p>
                        <p class="mt-2 text-sm text-ink-muted">ISSNs identify journals and are not issued by {{ brand('name') }}. You can look it up at <a href="https://portal.issn.org/" rel="noopener nofollow" class="text-brand underline">portal.issn.org</a>.</p>
                        @break
                    @case('invalid')
                        <p class="text-lg font-semibold">This is not a valid ID</p>
                        <p class="mt-2 text-sm text-ink-muted">Check it for typing mistakes. {{ id_label() }}s have 9 characters for people and 8 for organizations, and verification codes of certificates have 16.</p>
                        @break
                    @default
                        <p class="text-lg font-semibold">Nothing found with this ID</p>
                        <p class="mt-2 text-sm text-ink-muted">The ID has the right format, but it was never issued.</p>
                @endswitch
            </div>
        @elseif ($result['status_code'] === 'replaced')
            <div class="mt-6 space-y-4 border-t border-line pt-6" role="status">
                <p><span class="inline-flex items-center gap-1.5 rounded-full border border-warn px-3 py-1 text-sm font-semibold text-warn"><x-icon name="replace" class="size-5" />Replaced</span></p>
                <p class="text-sm">This certificate has been replaced and is no longer valid. Ask the holder for their current certificate.</p>
            </div>
        @else
            @php($tone = match ($result['status_code']) { 'valid' => 'text-ok border-ok', 'revoked' => 'text-bad border-bad', default => 'text-warn border-warn' })
            <div class="mt-6 space-y-4 border-t border-line pt-6" role="status">
                <p><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-semibold {{ $tone }}"><x-icon :name="match ($result['status_code']) { 'valid' => 'circle-check', 'revoked' => 'circle-x', default => 'help-circle' }" class="size-5" />{{ $result['status'] }}</span></p>
                @if ($isCredential && $result['status_code'] === 'revoked')
                    <p class="text-sm text-bad">This certificate has been revoked.</p>
                @endif

                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[11rem_1fr]">
                    <dt class="text-ink-subtle">{{ $result['holder_type'] === 'organization' ? 'Organization' : 'Name' }}</dt>
                    <dd>@if ($result['name']){{ $result['name'] }}@else<span class="text-ink-muted">Name withheld</span>@endif</dd>
                    @if ($isCredential)
                        <dt class="text-ink-subtle">Type</dt><dd>Membership certificate</dd>
                        <dt class="text-ink-subtle">Category when issued</dt><dd>{{ $result['category'] }}</dd>
                        <dt class="text-ink-subtle">Issued</dt><dd>{{ $result['issued_at'] }}</dd>
                        <dt class="text-ink-subtle">{{ id_label() }}</dt><dd class="font-mono">{{ $result['member_id'] }}</dd>
                        <dt class="text-ink-subtle">Membership</dt><dd>{{ $result['membership_status'] }}</dd>
                    @else
                        <dt class="text-ink-subtle">Category</dt><dd>{{ $result['category'] }}</dd>
                        <dt class="text-ink-subtle">Member since</dt><dd>{{ $result['member_since'] ?? '—' }}</dd>
                        @if ($result['expires_at'])<dt class="text-ink-subtle">Expires</dt><dd>{{ $result['expires_at'] }}</dd>@endif
                    @endif
                    <dt class="text-ink-subtle">Checked</dt><dd>{{ \Illuminate\Support\Carbon::parse($result['checked_at'])->toDayDateTimeString() }} UTC</dd>
                </dl>
            </div>
        @endif

        </div>
        <x-slot:aside>
            <section class="card">
                <h2 class="text-xl font-semibold">Check another ID</h2>
                <a href="{{ route('verify.form') }}" class="btn-secondary mt-3">Verify an ID</a>
            </section>
            @include('membership::verify._disclaimer')
        </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
