@php
    $analytics = app(\Modules\Platform\Services\Analytics::class);
    $state = match ($analytics->choice(request())) {
        'yes' => 'you accepted them',
        'no' => 'you rejected them',
        default => match ($analytics->answer(request())) {
            'yes' => 'on. Press "Reject" to turn them off',
            'no' => 'off, because your browser asks sites not to track you',
            default => 'you have not decided, so they are off',
        },
    };
@endphp
<div class="card my-4">
    <p class="font-semibold text-ink">Statistics cookies: {{ $state }}</p>
    <form method="post" action="{{ route('cookie-choice') }}" class="mt-3 grid max-w-xs grid-cols-2 gap-3">
        @csrf
        <button type="submit" name="choice" value="yes" class="btn-secondary">Accept</button>
        <button type="submit" name="choice" value="no" class="btn-secondary">Reject</button>
    </form>
</div>
