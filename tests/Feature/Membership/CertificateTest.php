<?php

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Identity\Models\NameChange;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\CertificateArt;
use Modules\Membership\Services\CertificateName;
use Modules\Membership\Services\CertificateNameFit;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Membership\Services\LatestCertificate;
use Modules\Membership\Services\MembershipPresenter;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\BrandImages;
use Modules\Platform\Services\SignatureImage;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

beforeEach(fn () => Storage::fake('private_documents'));

it('generates a PDF certificate on the private disk with a QR to the verify URL', function () {
    Notification::fake();
    $user = issuedMember(['name' => 'Ada Lovelace']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $pdf = Storage::disk('private_documents')->get($certificate->pdf_path);
    expect($pdf)->toStartWith('%PDF')
        ->and($certificate->pdf_sha256)->toBe(hash('sha256', $pdf))
        ->and($certificate->pdf_path)->toBe("certificates/{$certificate->ulid}-1.pdf")
        ->and($certificate->name_on_certificate)->toBe('Ada Lovelace')
        ->and($certificate->category_on_certificate)->toBe('Educator')
        ->and($certificate->status)->toBe(CertificateStatus::Valid);

    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->type() === 'certificate_ready');
});

it('renders the brand from the database, the QR SVG and the mandatory disclaimer', function () {
    settings()->set(['brand.name' => 'Open Scholars Test Brand']);
    $user = issuedMember();
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();

    $html = view('membership::certificate.pdf', [
        'brandName' => brand('name'), 'tagline' => 'A tagline', 'formalName' => '', 'website' => 'example.test', 'contact' => 'hello@example.test', 'art' => 'x', 'rule' => 'x', 'primary' => '#18284A', 'accent' => '#B8954A', 'goldText' => '#866a2e', 'signature' => null, 'signerName' => '', 'signerTitle' => '', 'logo' => null, 'seal' => null, 'name' => 'X', 'nameSize' => 26, 'nameLines' => ['X'], 'idLabel' => id_label(), 'memberId' => 'N',
        'issued' => 'today', 'certificateId' => $certificate->displayId(),
        'body' => 'b', 'disclaimer' => strtr(CertificateTemplate::activeFor(HolderType::Individual)->disclaimer_text, ['{brand}' => brand('name'), '{verify_page}' => 'u']),
        'qr' => 'data:image/svg+xml;base64,x',
    ])->render();

    expect($html)->toContain('Open Scholars Test Brand')
        ->toContain('It is not an academic degree, licence, accreditation')
        ->not->toContain('certified');

    $svg = app(CertificateRenderer::class)->qrSvg('https://example.test/verify/ABC');
    expect($svg)->toContain('<svg');
});

it('uses its own fonts, never writes beside them, and draws the frame in the brand colours', function () {
    $folder = resource_path('fonts/certificate');
    $files = fn () => collect(scandir($folder))->mapWithKeys(fn (string $f) => [$f => is_file("{$folder}/{$f}") ? hash_file('sha256', "{$folder}/{$f}") : ''])->all();
    $before = $files();
    $membership = membershipOf(issuedMember(['name' => 'Наталія Nguyễn']));
    $pdf = Storage::disk('private_documents')->get($membership->currentCertificate()->firstOrFail()->pdf_path);

    expect($pdf)->toContain('SourceSerif4Display-Semibold')->toContain('SourceSerif4-Regular')->not->toContain('DejaVu')
        ->and($files())->toBe($before);

    $page = (new CertificateArt)->page('#123456', '#b8954a');
    expect($page)->toContain('#123456')->and(simplexml_load_string($page))->not->toBeFalse();
});

it('rebuilds a certificate in place: same ID, issue date and category, new PDF', function () {
    $user = issuedMember(['name' => 'Before Name']);
    $membership = membershipOf($user);
    $first = $membership->currentCertificate()->firstOrFail();
    $user->update(['name' => 'After Name']);
    $this->actingAs($user)->put('/app/profile/roles', ['roles' => ['phd_scholar'], 'primary' => 'phd_scholar'])->assertSessionHasNoErrors();
    $this->travel(3)->days();

    GenerateCertificate::dispatchSync($membership->id, 'test');

    $rebuilt = MembershipCertificate::query()->where('membership_id', $membership->id)->sole();
    expect($rebuilt->public_id)->toBe($first->public_id)
        ->and($rebuilt->issued_at->equalTo($first->issued_at))->toBeTrue()
        ->and($rebuilt->category_on_certificate)->toBe('Educator')
        ->and($rebuilt->name_on_certificate)->toBe('After Name')
        ->and($rebuilt->revision)->toBe(2)
        ->and($rebuilt->pdf_path)->not->toBe($first->pdf_path)
        ->and(Storage::disk('private_documents')->allFiles('certificates'))->toBe([$rebuilt->pdf_path])
        ->and($rebuilt->pdf_sha256)->toBe(hash('sha256', Storage::disk('private_documents')->get($rebuilt->pdf_path)));
});

it('rebuilds every valid certificate from the command without changing IDs or reviving revoked ones', function () {
    $a = membershipOf(issuedMember());
    $b = membershipOf(issuedMember());
    $b->currentCertificate()->firstOrFail()->forceFill(['status' => CertificateStatus::Revoked])->save();
    $before = MembershipCertificate::query()->orderBy('id')->get(['public_id', 'status', 'issued_at'])->toArray();

    $this->artisan('membership:regenerate-certificates --force')->assertSuccessful();

    expect(MembershipCertificate::query()->orderBy('id')->get(['public_id', 'status', 'issued_at'])->toArray())->toBe($before)
        ->and($a->currentCertificate()->value('revision'))->toBe(2)
        ->and($b->certificates()->value('revision'))->toBe(1);
});

it('tells members about a new certificate, not about a new PDF of the same one', function () {
    $membership = membershipOf($user = issuedMember());
    $notices = fn () => $user->notifications()->get()->filter(fn ($n) => ($n->data['type'] ?? null) === 'certificate_ready')->count();
    expect($notices())->toBe(1);

    GenerateCertificate::dispatchSync($membership->id, 'branding_change');
    GenerateCertificate::dispatchSync($membership->id, 'name_change');
    expect($notices())->toBe(1);

    GenerateCertificate::dispatchSync($membership->id, 'test', replace: true);
    expect($notices())->toBe(2);
});

it('keeps the previous PDF when a rebuild fails', function () {
    $membership = membershipOf(issuedMember());
    $before = $membership->currentCertificate()->firstOrFail();
    $this->mock(CertificateRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('PDF engine failed'));

    expect(fn () => GenerateCertificate::dispatchSync($membership->id, 'test'))->toThrow(RuntimeException::class)
        ->and($before->fresh()->getAttributes())->toBe($before->getAttributes())
        ->and(Storage::disk('private_documents')->exists($before->pdf_path))->toBeTrue();
});

it('replaces a certificate with a new ID', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $first = $membership->currentCertificate()->firstOrFail();

    $this->actingAs($user)->post("/app/membership/{$membership->ulid}/replace")->assertSessionHasNoErrors();

    $new = $membership->currentCertificate()->firstOrFail();
    expect($first->fresh()->status)->toBe(CertificateStatus::Superseded)
        ->and($new->public_id)->not->toBe($first->public_id)
        ->and(PublicId::kindOf($new->public_id))->toBe(PublicIdKind::Credential)
        ->and(MembershipCertificate::query()->where('membership_id', $membership->id)->where('status', 'valid')->count())->toBe(1);
});

it('revokes certificates when the membership is revoked', function () {
    $user = issuedMember();
    app(ChangeMembershipStatus::class)->handle(membershipOf($user), MembershipStatus::Revoked, 'serious_breach', 'Fraud', staff()->id);

    expect(MembershipCertificate::query()->where('status', 'valid')->count())->toBe(0)
        ->and(MembershipCertificate::query()->value('revoke_reason'))->toBe('membership_revoked');
});

it('waits for a Latin-script name before printing names the PDF engine cannot shape', function () {
    $user = issuedMember(['name' => 'अदिति शर्मा']);
    $membership = membershipOf($user);

    expect(MembershipCertificate::query()->count())->toBe(0)
        ->and(CertificateName::printable('Zoë Ørsted-Ñúñez'))->toBeTrue()
        ->and(CertificateName::printable('Дмитрий'))->toBeTrue()
        ->and(CertificateName::printable('李华'))->toBeFalse();

    $this->actingAs($user)->get('/app/membership')->assertInertia(fn ($p) => $p->where('membership.needs_printable_name', true));

    // The old field is ignored: only a name that staff approved is printed.
    $this->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => false, 'certificate_name_latin' => 'Somebody Else'])->assertSessionHasNoErrors();
    $this->post('/app/profile/name-change', ['given_name' => 'अदिति', 'family_name' => 'शर्मा', 'name_latin' => 'Aditi Sharma', 'reason' => 'My name in Latin letters.'])->assertSessionHasNoErrors();
    expect(MembershipCertificate::query()->count())->toBe(0)->and($membership->fresh()->certificate_name_latin)->toBeNull();

    $this->actingAs(staff('verification_officer'))->post('/admin/name-changes/'.NameChange::query()->sole()->ulid.'/approve')->assertSessionHasNoErrors();
    expect(MembershipCertificate::query()->sole()->name_on_certificate)->toBe('Aditi Sharma');
});

it('shows the certificate in the browser, to its owner only', function () {
    $user = issuedMember();
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();
    $url = "/app/membership/certificates/{$certificate->ulid}/download";

    $shown = $this->actingAs($user)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($shown->headers->get('content-disposition'))->toStartWith('inline')->toContain('.pdf');
    $this->actingAs(member())->get($url)->assertNotFound();
    auth()->logout();
    $this->get($url)->assertRedirect('/login');
});

it('stops serving superseded certificates', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $old = $membership->currentCertificate()->firstOrFail();
    GenerateCertificate::dispatchSync($membership->id, 'test', replace: true);

    $this->actingAs($user)->get("/app/membership/certificates/{$old->ulid}/download")->assertNotFound();
});

it('creates a 7-day signed share link that stops working when the certificate is replaced', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->actingAs($user)->post("/app/membership/certificates/{$certificate->ulid}/share")->assertSessionHas('share_url');
    $url = session('share_url');
    auth()->logout();

    $shared = $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($shared->headers->get('content-disposition'))->toStartWith('inline');
    $this->get("/certificates/{$certificate->public_id}/shared")->assertForbidden(); // unsigned

    $this->travel(8)->days();
    $this->get($url)->assertForbidden();
    $this->travelBack();

    GenerateCertificate::dispatchSync($membership->id, 'test', replace: true);
    $this->get(URL::temporarySignedRoute('certificates.shared', now()->addDay(), ['certificate' => $certificate->public_id]))->assertNotFound();
});

it('always opens the latest certificate, with the same ID and issue date', function () {
    $user = issuedMember(['name' => 'Before Name']);
    $membership = membershipOf($user);
    $first = $membership->currentCertificate()->firstOrFail();
    $download = fn () => $this->actingAs($user)->get("/app/membership/certificates/{$first->ulid}/download")->assertOk()->streamedContent();
    Notification::fake();

    // Nothing has changed: the same file, however often it is opened and through whichever address.
    $download();
    $this->actingAs($user)->get("http://other.example/app/membership/certificates/{$first->ulid}/download");
    expect($first->fresh()->revision)->toBe(1);

    // Another name: also on the page, before anyone downloads.
    $user->forceFill(['name' => 'After Name'])->save();
    expect($this->actingAs($user)->get('/app/membership')->inertiaProps('membership.certificate.name'))->toBe('After Name');
    $pdf = $download();
    expect($first->fresh())
        ->revision->toBe(2)
        ->name_on_certificate->toBe('After Name')
        ->public_id->toBe($first->public_id)
        ->pdf_sha256->toBe(hash('sha256', $pdf))
        ->and($first->fresh()->issued_at->equalTo($first->issued_at))->toBeTrue();

    // Other brand colours, opened through a share link by someone without an account.
    settings()->set(['brand.primary_color' => '#123456']);
    auth()->logout();
    $url = URL::temporarySignedRoute('certificates.shared', now()->addDay(), ['certificate' => $first->public_id]);
    $this->get($url)->assertOk();
    $this->get($url)->assertOk();
    expect($first->fresh()->revision)->toBe(3);

    // No message each time, and the limit for replacements is untouched.
    Notification::assertNothingSent();
    expect(RateLimiter::attempts(MembershipPresenter::regenerateKey($membership)))->toBe(0);
});

it('opens the previous PDF when a new one cannot be made', function () {
    $user = issuedMember(['name' => 'Before Name']);
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();
    $user->forceFill(['name' => 'After Name'])->save();
    $renderer = Mockery::mock(CertificateRenderer::class, [app(BrandImages::class), new CertificateArt, new CertificateNameFit, app(SignatureImage::class)])->makePartial();
    $renderer->shouldReceive('render')->andThrow(new RuntimeException('no PDF'));
    $this->instance(CertificateRenderer::class, $renderer);

    $this->actingAs($user)->get("/app/membership/certificates/{$certificate->ulid}/download")->assertOk();
    expect($certificate->fresh())->revision->toBe(1)->name_on_certificate->toBe('Before Name');
});

it('leaves the certificate of a suspended member as it was', function () {
    $user = issuedMember(['name' => 'Before Name']);
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();
    app(ChangeMembershipStatus::class)->handle(membershipOf($user), MembershipStatus::Suspended, 'test');
    $user->forceFill(['name' => 'After Name'])->save();

    expect(app(LatestCertificate::class)->open($certificate->fresh())->revision)->toBe(1);
});

it('limits replacements, and prepares a certificate only when there is none', function () {
    settings()->set(['membership.certificate_regenerations_per_30_days' => 2]);
    $user = issuedMember();
    $membership = membershipOf($user);
    $post = fn (string $action) => $this->actingAs($user)->post("/app/membership/{$membership->ulid}/{$action}");

    $post('prepare')->assertSessionHasErrors(['certificate' => 'You already have a certificate.']);
    $post('replace')->assertSessionHasNoErrors();
    $post('replace')->assertSessionHasNoErrors();
    $post('replace')->assertSessionHasErrors(['certificate' => 'You have reached the limit of 2 new certificates in 30 days. Please try again later.']);
    expect(MembershipCertificate::query()->where('membership_id', $membership->id)->count())->toBe(3);

    RateLimiter::clear(MembershipPresenter::regenerateKey($membership));
    MembershipCertificate::query()->delete();
    $post('replace')->assertSessionHasErrors(['certificate' => 'There is no certificate to replace yet.']);
    $post('prepare')->assertSessionHasNoErrors();
    expect($membership->currentCertificate()->exists())->toBeTrue();
});

it('does not let another member change someone else\'s membership', function () {
    $membership = membershipOf(issuedMember());

    $this->actingAs(member())->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => true])->assertNotFound();
    $this->actingAs(member())->post("/app/membership/{$membership->ulid}/replace")->assertNotFound();
});

it('shows the organization membership only to its representatives', function () {
    $owner = member();
    $org = organization([], $owner);
    app(IssueMembership::class)->forOrganization($org);

    $this->actingAs($owner)->get("/app/org/{$org->ulid}/membership")->assertRedirect("/app/org/{$org->ulid}"); // the address in earlier e-mails
    $this->get("/app/org/{$org->ulid}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('parts.membership.membership.code', 'UN')->where('parts.membership.manage', true));
    $this->actingAs(member())->get("/app/org/{$org->ulid}")->assertForbidden();
});

/** What the view receives for this name, and the finished PDF. */
function printedCertificate(string $name): array
{
    $data = [];
    view()->composer('membership::certificate.pdf', function ($view) use (&$data) {
        $data = $view->getData();
    });
    $pdf = app(CertificateRenderer::class)->render(membershipOf(issuedMember()), CertificateTemplate::activeFor(HolderType::Individual), [
        'public_id' => '3GR0H7KTM54MZVPX', 'name' => $name, 'category' => 'Independent researcher', 'issued_at' => now(),
    ]);

    return [$data, preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf)];
}

it('stays on one page, with the name on at most two lines and never too small', function (string $name, int $lines, float $smallest) {
    [$data, $pages] = printedCertificate($name);

    expect($pages)->toBe(1)
        ->and($data['nameLines'])->toHaveCount($lines)
        ->and(preg_replace('/\s+/u', '', implode('', $data['nameLines'])))->toBe(preg_replace('/\s+/u', '', $name))
        ->and($data['nameSize'])->toBeGreaterThanOrEqual($smallest)->toBeLessThanOrEqual(CertificateNameFit::LARGEST);
})->with([
    'one letter' => ['O', 1, 39.0],
    'short' => ['Ada Lovelace', 1, 39.0],
    'medium, one smaller line' => ['Maria Fernanda de los Santos Villanueva-Echeverria', 1, 21.0],
    'very long' => [trim(str_repeat('Maximiliana Bartholomea ', 8)), 2, CertificateNameFit::SMALLEST],
    'one very long word' => [str_repeat('Wolfeschlegel', 9), 2, CertificateNameFit::SMALLEST],
    // The PDF engine cannot join these letters yet, so members give a Latin version (next test). The page must hold anyway.
    'Chinese' => ['欧阳娜娜', 1, 39.0],
    'long Chinese' => [str_repeat('欧阳娜娜', 12), 2, CertificateNameFit::SMALLEST],
    'Arabic' => ['أمينة عبد الرحمن الخوارزمي', 1, 21.0],
    'Devanagari' => ['अमृता शर्मा', 1, 39.0],
]);

it('shortens a name that cannot fit, instead of adding a page', function () {
    [$data, $pages] = printedCertificate(trim(str_repeat('WWWWWWWWWWWW ', 23)));

    expect($pages)->toBe(1)->and($data['nameSize'])->toBe(CertificateNameFit::SMALLEST)
        ->and($data['nameLines'])->toHaveCount(2)->and($data['nameLines'][1])->toEndWith('…');
});

it('prints the plain name, without titles that nobody checked', function (string $entered, string $printed) {
    expect(CertificateName::plain($entered))->toBe($printed);
})->with([
    ['Dr. Amina Okafor', 'Amina Okafor'], ['dr Amina Okafor', 'Amina Okafor'], ['Prof. Dr. med. Jan Weiß', 'Jan Weiß'],
    ['Assoc. Prof. Dr. Li Na', 'Li Na'], ['Prof.Dr. Ayşe Yılmaz', 'Ayşe Yılmaz'], ['Mrs. Ann Lee', 'Ann Lee'],
    ['Er. Ravi Kumar', 'Ravi Kumar'], ['John Smith, PhD, MSc', 'John Smith'], ['John Smith Ph.D.', 'John Smith'], ['др. Иван Петров', 'Иван Петров'],
    // Names that only look like titles stay.
    ['Md Rahman', 'Md Rahman'], ['Rahman, Md', 'Rahman, Md'], ['Drew Mason', 'Drew Mason'], ['Eng Wei Tan', 'Eng Wei Tan'],
    ['Hon Chan', 'Hon Chan'], ['Medina Alvarez', 'Medina Alvarez'], ['Missy Elliott', 'Missy Elliott'], ['Profeta Ruiz', 'Profeta Ruiz'], ['Dr.', 'Dr.'],
]);

it('leaves titles out of a member\'s certificate, but never changes the name of an organization', function () {
    expect(membershipOf(issuedMember(['name' => 'Prof. Dr. Ada Lovelace']))->currentCertificate()->firstOrFail()->name_on_certificate)->toBe('Ada Lovelace');

    $organization = claimOrganization(organization(['official_name' => 'Dr. Example College']), member());
    $membership = app(IssueMembership::class)->forOrganization($organization);
    expect(CertificateName::forMembership($membership))->toBe('Dr. Example College');
});

it('says each fact once', function () {
    [$data] = printedCertificate('Ada Lovelace');

    expect(preg_replace('/\s+/', ' ', $data['body']))->toBe('is a registered member of '.brand('name').' in the category<br /> <span class="category">Independent Researcher</span><br /> and part of its worldwide community of scholars.');
    $html = view('membership::certificate.pdf', $data)->render();
    expect($html)->toContain('This is to certify that')->toContain('Scan to verify')->not->toContain('Certificate ID')->not->toContain('<table class="meta"')
        ->and(substr_count($html, 'Ada Lovelace'))->toBe(1)
        ->and(substr_count($html, 'Independent Researcher'))->toBe(1)
        ->and(substr_count($html, $data['memberId']))->toBe(1)
        ->and(substr_count($html, 'Issued '.$data['issued']))->toBe(1)
        ->and(substr_count($html, '3GR0-H7KT-M54M-ZVPX'))->toBe(2) // under the QR code, and in the title of the document
        ->and($data['disclaimer'])->toEndWith('Check the current status at '.preg_replace('#^https?://#', '', config('app.url')).'/verify.');
});

it('prints a typed name and title on the signature line, or the membership office', function () {
    [$data] = printedCertificate('Ada Lovelace');
    expect(view('membership::certificate.pdf', $data)->render())->toContain(e(brand('name')).' Membership Office')->toContain('Issuing office')->not->toContain('Authorized signatory');

    settings()->set(['membership.signer_name' => 'Grace <Example>', 'membership.signer_title' => 'President']);
    [$data, $pages] = printedCertificate('Ada Lovelace');
    expect(view('membership::certificate.pdf', $data)->render())->toContain('Grace &lt;Example&gt;')->toContain('President')
        ->and($pages)->toBe(1);
});

it('does not print the office below a scanned signature', function () {
    settings()->set(['membership.signature_style' => 'image']);
    $dot = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    app()->instance(SignatureImage::class, Mockery::mock(SignatureImage::class, ['dataUri' => $dot, 'exists' => true]));
    [$data] = printedCertificate('Ada Lovelace');
    expect(view('membership::certificate.pdf', $data)->render())->toContain('Authorized signatory')->not->toContain('Membership Office');
});

it('stays on one page with a scanned signature and a very long name', function () {
    settings()->set(['membership.signer_name' => 'Grace Example', 'membership.signature_style' => 'image']);
    $dot = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    app()->instance(SignatureImage::class, Mockery::mock(SignatureImage::class, ['dataUri' => $dot, 'exists' => true]));
    [$data, $pages] = printedCertificate(trim(str_repeat('Maximiliana Bartholomea ', 5)));
    expect(view('membership::certificate.pdf', $data)->render())->toContain('signature scanned')->toContain('Grace Example')->and($pages)->toBe(1);
});

it('updates the standard wording, leaves wording that staff changed, and keeps every ID and issue date', function () {
    [$shorter, $ownLine] = array_map(fn (string $file) => require base_path("modules/Membership/Database/Migrations/2026_12_27_{$file}.php"), ['003900_shorten_certificate_wording', '004000_put_certificate_category_on_its_own_line']);
    $texts = fn () => DB::table('certificate_templates')->orderBy('holder_type')->pluck('body_text', 'holder_type')->all();
    $new = $texts();

    $ownLine->down();
    expect($texts()['individual'])->toContain('in the category of {category},');
    $shorter->down();
    $user = issuedMember(); // with a certificate in the old wording
    $before = membershipOf($user)->currentCertificate()->firstOrFail();
    expect($texts()['individual'])->toContain('{member_name}')->and($texts()['organization'])->toContain('{member_name}')
        ->and(DB::table('certificate_templates')->where('disclaimer_text', 'like', '%{verify_url}.')->count())->toBe(2);
    DB::table('certificate_templates')->where('holder_type', 'organization')->update(['body_text' => 'Our own wording for {member_name}.']);
    $shorter->up();
    $ownLine->up();
    expect($texts()['individual'])->toBe($new['individual'])->and($texts()['organization'])->toBe('Our own wording for {member_name}.')
        ->and(DB::table('certificate_templates')->where('disclaimer_text', 'like', '%{verify_page}.')->count())->toBe(2);

    $this->travel(3)->days();
    $this->actingAs($user)->get("/app/membership/certificates/{$before->ulid}/download")->assertOk();
    expect($before->fresh())->revision->toBe(2)->public_id->toBe($before->public_id)->category_on_certificate->toBe($before->category_on_certificate)
        ->and($before->fresh()->issued_at->equalTo($before->issued_at))->toBeTrue()
        ->and(MembershipCertificate::query()->count())->toBe(1);
});

it('keeps a white margin for home printers and a disclaimer of at least 7 pt on A4', function () {
    settings()->set(['membership.signer_name' => '']);
    $page = simplexml_load_string((new CertificateArt)->page('#18284a', '#b8954a'));
    $edges = array_map(fn ($r) => (float) $r['x'] - (float) $r['stroke-width'] / 2, iterator_to_array($page->rect, false));
    expect(min($edges))->toBeGreaterThanOrEqual(8.0)->toBeLessThanOrEqual(10.0);

    [$data] = printedCertificate('Ada Lovelace');
    expect(preg_match('/\.disclaimer \{[^}]*font-size: ([\d.]+)pt/', view('membership::certificate.pdf', $data)->render(), $size))->toBe(1)
        ->and((float) $size[1])->toBeGreaterThanOrEqual(7.0);
});

it('escapes the wording, and prints the category in the medium weight', function () {
    $template = CertificateTemplate::activeFor(HolderType::Individual);
    $template->forceFill(['body_text' => '<b>x</b> member of {brand}, {category}'])->save();
    settings()->set(['brand.name' => 'A & B']);
    $data = [];
    view()->composer('membership::certificate.pdf', function ($view) use (&$data) {
        $data = $view->getData();
    });
    $pdf = app(CertificateRenderer::class)->render(membershipOf(issuedMember()), $template->fresh(), ['public_id' => '3GR0H7KTM54MZVPX', 'name' => 'X', 'category' => 'Publishing & <Review>', 'issued_at' => now()]);

    expect($data['body'])->toBe('&lt;b&gt;x&lt;/b&gt; member of A &amp; B, <span class="category">Publishing &amp; &lt;Review&gt;</span>')
        ->and($pdf)->toContain('SourceSerif4-Medium');
});

it('prints categories in title case', function (string $stored, string $printed) {
    expect(CertificateRenderer::titleCase($stored))->toBe($printed);
})->with([
    ['Independent researcher', 'Independent Researcher'], ['publishing & review', 'Publishing & Review'], ['Academic Society or Association', 'Academic Society or Association'],
    ['student (part-time)', 'Student (Part-Time)'], ['R&D company', 'R&D Company'], ['of counsel', 'Of Counsel'], ["master's student", "Master's Student"], ['élève', 'Élève'],
]);
