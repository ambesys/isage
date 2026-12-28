@php($choice = app(\Modules\Platform\Services\Analytics::class)->choice(request()))
<div class="card my-4">
    <p class="font-semibold text-ink">Statistics cookies: {{ ['yes' => 'you accepted them', 'no' => 'you rejected them'][$choice] ?? 'you have not decided, so they are off' }}</p>
    <form method="post" action="{{ route('cookie-choice') }}" class="mt-3 grid max-w-xs grid-cols-2 gap-3">
        @csrf
        <button type="submit" name="choice" value="yes" class="btn-secondary">Accept</button>
        <button type="submit" name="choice" value="no" class="btn-secondary">Reject</button>
    </form>
</div>
