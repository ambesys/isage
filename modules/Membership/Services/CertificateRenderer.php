<?php

namespace Modules\Membership\Services;

use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\Membership;
use Modules\Platform\Services\BrandImages;
use Modules\Platform\Services\SignatureImage;
use Modules\Shared\Support\PublicId;

/**
 * Renders a certificate PDF. Brand name, colours and logo are read from the
 * DB settings at render time. The QR code is an SVG of the verification URL.
 */
class CertificateRenderer
{
    private const FONTS = 'fonts/certificate';

    public function __construct(private BrandImages $images, private CertificateArt $art, private CertificateNameFit $nameFit, private SignatureImage $signature) {}

    /**
     * Canonical form: uppercase, no dashes. Works for people, organizations and credentials.
     * Always the site's own address, also when a page was opened through another one.
     */
    public static function verifyUrl(string $publicId): string
    {
        return rtrim((string) config('app.url'), '/').'/verify/'.$publicId;
    }

    /**
     * @param  array{public_id: string, name: string, category: string, issued_at: CarbonInterface}  $certificate
     */
    public function render(Membership $membership, CertificateTemplate $template, array $certificate): string
    {
        $pdf = Pdf::setOption(['fontDir' => resource_path(self::FONTS), 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);
        $pdf->getDomPDF()->getFontMetrics()->loadFontFamilies(); // reads our own fonts from the folder above

        $fitted = $this->nameFit->fit($certificate['name'], $pdf->getDomPDF());

        return $pdf->loadView('membership::certificate.pdf', $this->printed($membership, $template, $certificate) + [
            'nameSize' => $fitted['size'],
            'nameLines' => $fitted['lines'],
            'qr' => $this->dataUri($this->qrSvg(self::verifyUrl($certificate['public_id']))),
            'art' => $this->dataUri($this->art->page((string) brand('primary_color'), (string) brand('accent_color'))),
            'rule' => $this->dataUri($this->art->rule((string) brand('accent_color'))),
        ])->setPaper('a4', 'landscape')->output();
    }

    /**
     * Changes when anything on the PDF would look different: text, brand, logo or layout.
     *
     * @param  array{public_id: string, name: string, category: string, issued_at: CarbonInterface}  $certificate
     */
    public function designHash(Membership $membership, CertificateTemplate $template, array $certificate): string
    {
        return hash('sha256', serialize($this->printed($membership, $template, $certificate))
            .hash_file('sha256', __DIR__.'/../resources/views/certificate/pdf.blade.php').hash_file('sha256', __DIR__.'/CertificateArt.php').hash_file('sha256', __DIR__.'/CertificateNameFit.php'));
    }

    /**
     * @param  array{public_id: string, name: string, category: string, issued_at: CarbonInterface}  $certificate
     * @return array<string, string|null>
     */
    private function printed(Membership $membership, CertificateTemplate $template, array $certificate): array
    {
        $memberId = (string) $membership->displayId();
        $website = (string) preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'));

        $replace = [
            '{brand}' => (string) brand('name'),
            '{member_name}' => $certificate['name'],
            '{id_label}' => id_label(),
            '{member_id}' => $memberId,
            '{category}' => self::titleCase($certificate['category']),
            '{issue_date}' => $certificate['issued_at']->format('j F Y'),
            '{verify_url}' => self::verifyUrl($certificate['public_id']),
            '{verify_page}' => $website.'/verify',
        ];

        return [
            'brandName' => (string) brand('name'),
            'tagline' => (string) brand('tagline'),
            'formalName' => (string) brand('formal_name'),
            'website' => $website,
            'contact' => (string) settings('contact.public_email'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'goldText' => $this->art->readable((string) brand('accent_color')),
            // A typed name or a scanned signature. Without either there is no signature line (PRD 4.4).
            'signature' => settings('membership.signature_style') === 'image' ? $this->signature->dataUri() : null,
            ...$this->signer(),
            'logo' => $this->images->dataUri('logo_light'),
            'seal' => $this->images->dataUri('certificate_seal'),
            'name' => $certificate['name'],
            'idLabel' => id_label(),
            'memberId' => $memberId,
            'issued' => $certificate['issued_at']->format('j F Y'),
            'certificateId' => PublicId::display($certificate['public_id']),
            // HTML: everything is escaped, and only the category gets a tag.
            'body' => nl2br(strtr(e($template->body_text), ['{category}' => '<span class="category">'.e(self::titleCase($certificate['category'])).'</span>'] + array_map(e(...), $replace))),
            'disclaimer' => strtr($template->disclaimer_text, $replace),
        ];
    }

    /**
     * Without a name in the settings, the membership office issues the certificate.
     * An uploaded signature belongs to a person, so the office is not printed below it.
     *
     * @return array{signerName: string, signerTitle: string}
     */
    private function signer(): array
    {
        $name = trim((string) settings('membership.signer_name'));
        $title = trim((string) settings('membership.signer_title'));
        $scanned = settings('membership.signature_style') === 'image' && $this->signature->exists();

        return $name === '' && ! $scanned
            ? ['signerName' => brand('name').' Membership Office', 'signerTitle' => $title ?: 'Issuing office']
            : ['signerName' => $name, 'signerTitle' => $title ?: 'Authorized signatory'];
    }

    /** Capital letters as in a title: "Independent Researcher", "Academic Society or Association". Other letters stay as they are. */
    public static function titleCase(string $text): string
    {
        return (string) preg_replace_callback('/(?<![\p{L}\p{N}\'’])\p{Ll}[\p{L}\p{N}\'’]*/u',
            fn (array $m) => $m[0][1] > 0 && in_array($m[0][0], ['a', 'an', 'and', 'at', 'by', 'for', 'in', 'of', 'on', 'or', 'the', 'to', 'with'], true) ? $m[0][0] : mb_strtoupper(mb_substr($m[0][0], 0, 1)).mb_substr($m[0][0], 1),
            $text, flags: PREG_OFFSET_CAPTURE);
    }

    private function dataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function qrSvg(string $data): string
    {
        // No background: the paper shows through. The empty space around the code comes from the page layout.
        $renderer = new ImageRenderer(new RendererStyle(240, 0, null, null, Fill::uniformColor(new Alpha(0, new Rgb(255, 255, 255)), new Rgb(0, 0, 0))), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($data);
    }
}
