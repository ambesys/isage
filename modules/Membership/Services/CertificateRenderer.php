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
use Modules\Shared\Support\PublicId;
use Throwable;

/**
 * Renders a certificate PDF. Brand name, colours and logo are read from the
 * DB settings at render time. The QR code is an SVG of the verification URL.
 */
class CertificateRenderer
{
    /** Canonical form: uppercase, no dashes. Works for people, organizations and credentials. */
    public static function verifyUrl(string $publicId): string
    {
        return url('/verify/'.$publicId);
    }

    /**
     * @param  array{public_id: string, name: string, category: string, issued_at: CarbonInterface}  $certificate
     */
    public function render(Membership $membership, CertificateTemplate $template, array $certificate): string
    {
        $memberId = (string) $membership->displayId();
        $verifyUrl = self::verifyUrl($certificate['public_id']);

        $replace = [
            '{brand}' => (string) brand('name'),
            '{member_name}' => $certificate['name'],
            '{id_label}' => id_label(),
            '{member_id}' => $memberId,
            '{category}' => $certificate['category'],
            '{issue_date}' => $certificate['issued_at']->format('j F Y'),
            '{verify_url}' => $verifyUrl,
        ];

        return Pdf::loadView('membership::certificate.pdf', [
            'brandName' => (string) brand('name'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'logo' => $this->logoDataUri(),
            'name' => $certificate['name'],
            'idLabel' => id_label(),
            'memberId' => $memberId,
            'category' => $certificate['category'],
            'holderLabel' => $membership->isIndividual() ? 'Member' : 'Organization member',
            'issued' => $certificate['issued_at']->format('j F Y'),
            'certificateId' => PublicId::display($certificate['public_id']),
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
