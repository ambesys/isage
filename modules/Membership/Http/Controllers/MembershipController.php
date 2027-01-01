<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\CertificateName;
use Modules\Membership\Services\LatestCertificate;
use Modules\Membership\Services\MembershipCard;
use Modules\Membership\Services\MembershipPresenter;
use Modules\Membership\Services\SharePrompts;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Http\Middleware\SecurityHeaders;
use Modules\Platform\Services\Audit;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Shared\Contracts\MemberPass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Member area: /app/membership. An organization's membership is part of its workspace (OrganizationMembershipPart).
 * Certificates are only ever streamed through here (or a signed share link).
 */
class MembershipController
{
    public function show(Request $request, MembershipPresenter $presenter, MemberCardDetails $details, MemberPass $pass): Response
    {
        return Inertia::render('App/Membership/Show', [
            'membership' => $presenter->present(Membership::query()->where('user_id', $request->user()->id)->first()),
            'pass' => $pass->for($request->user()->id),
            'hasPhoto' => $details->hasPhoto($request->user()->id),
            'shareUrl' => session('share_url'),
        ]);
    }

    public function update(Request $request, Membership $membership, Audit $audit): RedirectResponse
    {
        $this->authorizeManage($request->user(), $membership);

        $data = $request->validate([
            'public_name_on_verify' => ['required', 'boolean'],
            'show_title' => ['sometimes', 'boolean'],
            // Organizations only. A member's name changes by request (Identity, NameChanges).
            'certificate_name_latin' => [Rule::excludeIf($membership->isIndividual()), 'nullable', 'string', 'max:200', function (string $attr, mixed $value, \Closure $fail) {
                if ($value !== null && ! CertificateName::printable(trim((string) $value))) {
                    $fail('Please use Latin letters (A–Z, including accented letters) for the printed name.');
                }
            }],
        ]);

        if (! $membership->isIndividual()) {
            $data['public_name_on_verify'] = true; // organization names are public anyway
        }

        $latinChanged = trim((string) ($data['certificate_name_latin'] ?? '')) !== trim((string) $membership->certificate_name_latin);

        $membership->forceFill([
            'public_name_on_verify' => (bool) $data['public_name_on_verify'],
            'show_title' => (bool) ($data['show_title'] ?? $membership->show_title),
            'certificate_name_latin' => ($latin = trim((string) ($data['certificate_name_latin'] ?? ''))) === '' ? null : $latin,
        ])->save();

        $audit->record('membership.settings_updated', $membership, [
            'public_name_on_verify' => $membership->public_name_on_verify, 'show_title' => $membership->show_title, 'certificate_name_changed' => $latinChanged,
        ]);

        // The first certificate may have waited for this name. An existing one updates when it is opened.
        if ($latinChanged && $membership->status === MembershipStatus::Active && ! $membership->currentCertificate()->exists()) {
            GenerateCertificate::dispatch($membership->id, 'name_change', $request->user()->id);
        }

        return back()->with('success', 'Membership settings saved.'.($latinChanged ? ' Your certificate will show the new name when you download it.' : ''));
    }

    /** One of the two popups on Home was shown, or the member does not want it again. */
    public function prompt(Request $request, SharePrompts $prompts): HttpResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(SharePrompts::KINDS)], 'answer' => ['required', Rule::in(['shown', 'end'])]]);
        $membership = Membership::query()->where('user_id', $request->user()->id)->firstOrFail();
        $data['answer'] === 'end' ? $prompts->end($membership, $data['kind']) : $prompts->shown($membership, $data['kind']);

        return response()->noContent();
    }

    /** "Add to LinkedIn" and "Share a post", in a popup over the member's own profile page. */
    public function popup(Request $request, string $kind, MemberPass $pass): Response
    {
        $request->attributes->set(SecurityHeaders::OWN_FRAME, true);
        $data = $pass->for($request->user()->id);
        abort_unless(isset($data['linkedin']), 404);

        return Inertia::render('App/Membership/Popup', ['kind' => $kind, 'pass' => $data]);
    }

    /** Asks again for a first certificate that never arrived. */
    public function prepare(Request $request, Membership $membership): RedirectResponse
    {
        $this->queueCertificate($request, $membership, replace: false);

        return back()->with('success', 'Your certificate is being prepared.');
    }

    /** New certificate ID; every copy of the old one shows "replaced". */
    public function replace(Request $request, Membership $membership): RedirectResponse
    {
        $this->queueCertificate($request, $membership, replace: true);

        return back()->with('success', 'A new certificate is being prepared. Copies of the old one will show "replaced".');
    }

    private function queueCertificate(Request $request, Membership $membership, bool $replace): void
    {
        $this->authorizeManage($request->user(), $membership);
        abort_unless($membership->status === MembershipStatus::Active, 404);

        if ($replace !== $membership->currentCertificate()->exists()) {
            throw ValidationException::withMessages(['certificate' => $replace ? 'There is no certificate to replace yet.' : 'You already have a certificate.']);
        }

        $this->consumeRegeneration($membership);
        GenerateCertificate::dispatch($membership->id, 'member_request', $request->user()->id, $replace);
    }

    /** Shown in the browser (the page opens it in a new window), where it can be saved or printed. */
    public function download(Request $request, MembershipCertificate $certificate, LatestCertificate $latest): StreamedResponse
    {
        $this->authorizeView($request->user(), $certificate->membership);
        abort_unless($certificate->status === CertificateStatus::Valid, 404);
        $certificate = $latest->open($certificate);
        abort_unless($certificate->pdf_path !== null, 404);

        return Storage::disk('private_documents')->response($certificate->pdf_path, MembershipPresenter::downloadName($certificate), [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The member's own card, made new each time and never stored. */
    public function card(Request $request, string $format, MembershipCard $card): HttpResponse
    {
        $membership = Membership::query()->where('user_id', $request->user()->id)->first();
        abort_unless($membership && MembershipCard::available($membership), 404);

        return response($card->render($membership, $format, $request->boolean('photo', true)), 200, [
            'Content-Type' => $format === 'phone' ? 'image/png' : 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.MembershipCard::fileName($membership, $format).'"',
        ]);
    }

    public function share(Request $request, MembershipCertificate $certificate, Audit $audit): RedirectResponse
    {
        $this->authorizeManage($request->user(), $certificate->membership);
        abort_unless($certificate->status === CertificateStatus::Valid && $certificate->pdf_path, 404);

        $url = URL::temporarySignedRoute('certificates.shared', now()->addDays(7), ['certificate' => $certificate->public_id]);
        $audit->record('certificate.share_link_created', $certificate, ['expires_in_days' => 7]);

        return back()->with('share_url', $url)->with('success', 'Share link created. It works for 7 days.');
    }

    private function consumeRegeneration(Membership $membership): void
    {
        $key = MembershipPresenter::regenerateKey($membership);
        $max = (int) settings('membership.certificate_regenerations_per_30_days');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['certificate' => 'You have reached the limit of '.$max.' new certificates in 30 days. Please try again later.']);
        }

        RateLimiter::hit($key, 60 * 60 * 24 * 30);
    }

    private function authorizeView(User $user, Membership $membership): void
    {
        $allowed = $membership->isIndividual()
            ? $membership->user_id === $user->id
            : $membership->organization?->roleOf($user) !== null;

        abort_unless($allowed, 404);
    }

    private function authorizeManage(User $user, Membership $membership): void
    {
        $allowed = $membership->isIndividual()
            ? $membership->user_id === $user->id
            : ($membership->organization?->roleOf($user)?->atLeast(OrgRole::Admin) ?? false);

        abort_unless($allowed, 404);
    }
}
