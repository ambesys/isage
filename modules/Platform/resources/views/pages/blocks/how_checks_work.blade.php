<div role="list" aria-label="How a check works" data-animate class="grid grid-cols-2 gap-6 py-4 sm:grid-cols-4">
    @foreach ([['claim', 'Claim', 'You choose one item on your profile.'], ['evidence', 'Evidence', 'You confirm a work e-mail, ask your organization or upload documents.'], ['review', 'Review', 'We check that evidence against that item only.'], ['badge', 'Badge', 'The item shows what was checked, how and when.']] as [$scene, $heading, $text])
        <div role="listitem" style="--step:{{ $loop->index }}"><x-art.scene :name="$scene" class="h-auto w-full max-w-40" /><p class="mt-2 font-semibold text-ink">{{ $loop->iteration }}. {{ $heading }}</p><p class="text-sm">{{ $text }}</p></div>
    @endforeach
</div>
