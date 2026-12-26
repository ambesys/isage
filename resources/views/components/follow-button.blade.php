{{-- $follow comes from the Networking module, only for signed-in members. --}}
@props(['follow'])
<form method="POST" action="{{ $follow['url'] }}" {{ $attributes }}>
    @csrf
    @if ($follow['on'])
        @method('DELETE')
        <button type="submit" class="btn-secondary" aria-label="Unfollow {{ $follow['name'] }}">Unfollow</button>
    @else
        <button type="submit" class="btn-primary" aria-label="Follow {{ $follow['name'] }}">Follow</button>
    @endif
</form>
