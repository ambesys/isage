{{-- Asks once, before anything of Google is loaded, where consent is needed first (Analytics). Both answers look the same. A plain form, so it works without JavaScript. --}}
@if (app(\Modules\Platform\Services\Analytics::class)->asks(request()))
    <section aria-labelledby="cookie-question" class="fixed inset-x-0 bottom-[calc(3.75rem+env(safe-area-inset-bottom))] z-50 border-t-2 border-brand bg-paper shadow-lg lg:bottom-0 print:hidden">
        <div class="container-page flex flex-col gap-4 py-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="max-w-reading text-sm">
                <h2 id="cookie-question" class="text-base font-semibold">May we count visits?</h2>
                <p class="mt-1 text-ink-muted">With your permission, Google Analytics sets cookies and tells us which public pages are used. Nothing is loaded from Google before you accept. You can change your mind on the <a href="{{ url('/cookies') }}" class="text-brand underline">cookie page</a>.</p>
            </div>
            <form method="post" action="{{ route('cookie-choice') }}" class="grid shrink-0 grid-cols-2 gap-3">
                @csrf
                <button type="submit" name="choice" value="yes" class="btn-secondary">Accept</button>
                <button type="submit" name="choice" value="no" class="btn-secondary">Reject</button>
            </form>
        </div>
    </section>
@endif
