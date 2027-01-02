{{-- Signed-in members, on every page except the staff area: a button at the right edge that opens a small form
     (resources/js/feedback.js). Without JavaScript it leads to the contact form. --}}
@php($user = auth()->user())
@if ($user?->hasVerifiedEmail() && ! request()->is('admin', 'admin/*') && ! request()->attributes->getBoolean(\Modules\Platform\Http\Middleware\SecurityHeaders::OWN_FRAME))
    <a href="{{ route('contact', ['topic' => 'feedback']) }}" data-feedback-open aria-haspopup="dialog"
        class="fixed right-4 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-30 flex size-12 items-center justify-center rounded-full bg-brand text-white shadow-lg ring-2 ring-paper hover:brightness-110 lg:top-1/2 lg:right-0 lg:bottom-auto lg:size-auto lg:-translate-y-1/2 lg:rotate-180 lg:rounded-r-md lg:rounded-l-none lg:px-2 lg:py-4 lg:[writing-mode:vertical-rl] print:hidden">
        <x-icon name="message" class="size-5! lg:hidden" /><span class="sr-only text-sm font-semibold lg:not-sr-only">Feedback</span>
    </a>
    <dialog data-feedback class="popup" aria-labelledby="feedback-h">
        <div class="flex items-start gap-3">
            <h2 id="feedback-h" class="min-w-0 flex-1 self-center text-xl font-semibold">Share your feedback</h2>
            <button type="button" data-feedback-close class="-mt-1 -mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-sage-tint hover:text-brand"><x-icon name="x" class="size-5!" /><span class="sr-only">Close</span></button>
        </div>
        <form class="mt-3 space-y-4 text-sm" action="{{ route('feedback') }}">
            <div>
                <label for="feedback-text" class="block font-semibold">What works well, and what could be better?</label>
                <textarea id="feedback-text" name="body" rows="5" required minlength="5" maxlength="2000" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2"></textarea>
            </div>
            <p class="text-ink-muted">We also receive your name, your e-mail address and the address of this page. Our staff may reply by e-mail.</p>
            <button class="btn-primary">Send feedback</button>
        </form>
        <p role="status" class="mt-3 text-sm font-semibold"></p>
    </dialog>
@endif
