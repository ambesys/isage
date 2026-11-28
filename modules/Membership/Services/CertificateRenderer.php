<?php

namespace Modules\Membership\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\Membership;
use Modules\Platform\Models\BrandAsset;
use Throwable;

/**
 * Renders a certificate PDF. Brand name, colours and logo are read from the
 * DB settings at render time. The QR code is an SVG of the verification URL.
 */
class CertificateRenderer
{
    /** Numbers only contain A–Z, 0–9, "-" and "/" (NumberFormats::validatePattern), so they are URL-safe as-is. */
    public static function verifyUrl(string $number, ?string $certificateUlid = null): string
    {
        return url('/verify/'.$number).($certificateUlid ? '?c='.$certificateUlid : '');
    }

    /**
     * @param  array{ulid: string, name: string, category: string, issued_at: CarbonInterface}  $certificate
     */
    public function render(Membership $membership, CertificateTemplate $template, array $certificate): string
    {
        $number = (string) $membership->membership_number;
        $verifyUrl = self::verifyUrl($number, $certificate['ulid']);

        $replace = [
            '{brand}' => (string) brand('name'),
            '{member_name}' => $certificate['name'],
            '{membership_number}' => $number,
            '{category}' => $certificate['category'],
            '{issue_date}' => $certificate['issued_at']->format('j F Y'),
            '{verify_url}' => self::verifyUrl($number),
        ];

        return Pdf::loadView('membership::certificate.pdf', [
            'brandName' => (string) brand('name'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'logo' => $this->logoDataUri(),
            'name' => $certificate['name'],
            'number' => $number,
            'category' => $certificate['category'],
            'holderLabel' => $membership->isIndividual() ? 'Member' : 'Organization member',
            'issued' => $certificate['issued_at']->format('j F Y'),
            'certificateId' => $certificate['ulid'],
            'statusAtIssue' => ucfirst($membership->status->value),
            'body' => strtr($template->body_text, $replace),
            'disclaimer' => strtr($template->disclaimer_text, $replace),
            'verifyUrl' => $verifyUrl,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($verifyUrl)),
        ])->setPaper('a4', 'landscape')->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true])->output();
    }

    public function qrSvg(string $data): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($data);
    }

    private function logoDataUri(): ?string
    {
        try {
            $asset = BrandAsset::query()->where('kind', 'logo_light')->first();
            if (! $asset || ! in_array($asset->mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                return null;
            }

            return 'data:'.$asset->mime.';base64,'.base64_encode((string) Storage::disk($asset->disk)->get($asset->path));
        } catch (Throwable) {
            return null;
        }
    }
}
