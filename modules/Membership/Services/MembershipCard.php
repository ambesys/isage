<?php

namespace Modules\Membership\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Platform\Services\BrandImages;
use Modules\Shared\Contracts\MemberCardDetails;

/**
 * The membership card (PRD, "iSage membership card"): in card size, or at the
 * same size on an A4 page to print and cut out. Always made new from current
 * data and never stored. It is not proof of identity and must never look like,
 * or be called, an official document.
 */
class MembershipCard
{
    public const FORMATS = ['card', 'a4'];

    /** Bank card size in mm, upright. */
    private const WIDTH = 54.0;

    private const HEIGHT = 85.6;

    private const TEXT_WIDTH = 46.0;

    /** Where there is no photo: a plain head and shoulders. */
    private const PERSON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#ece7d9"/><circle cx="50" cy="38" r="17" fill="%1$s"/><path d="M16 100 C16 74 31 62 50 62 C69 62 84 74 84 100 Z" fill="%1$s"/></svg>';

    private const POINTS = 72 / 25.4;

    public function __construct(private BrandImages $images, private CertificateArt $art, private CertificateRenderer $certificates, private MemberCardDetails $details) {}

    /** Only for an active individual membership with a name the PDF engine can print. */
    public static function available(Membership $membership): bool
    {
        return $membership->isIndividual() && $membership->status === MembershipStatus::Active
            && $membership->public_id !== null && CertificateName::forMembership($membership) !== null;
    }

    public function render(Membership $membership, string $format, bool $withPhoto): string
    {
        $pdf = Pdf::setOption(['fontDir' => resource_path('fonts/certificate'), 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);
        $pdf->getDomPDF()->getFontMetrics()->loadFontFamilies();
        $photo = $withPhoto ? $this->details->photo((int) $membership->user_id) : null;
        $affiliations = $this->details->affiliations((int) $membership->user_id);
        $fit = fn (string $text, float $width, float $largest, float $smallest, int $lines, string $font = 'certificate text') => $this->fit($pdf->getDomPDF(), $text, $width, $largest, $smallest, $lines, $font);

        $name = $fit((string) CertificateName::forMembership($membership), self::TEXT_WIDTH, 14, 8, 2, 'certificate display');

        return $pdf->loadView('membership::card.pdf', [
            'a4' => $format === 'a4',
            'brandName' => (string) brand('name'),
            'tagline' => (string) brand('tagline'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'goldText' => $this->art->readable((string) brand('accent_color')),
            'logo' => $this->images->dataUri('logo_dark'),
            'hasPhoto' => $photo !== null,
            'picture' => $photo !== null ? 'data:image/jpeg;base64,'.base64_encode($photo) : 'data:image/svg+xml;base64,'.base64_encode(sprintf(self::PERSON, '#8d93a3')),
            'name' => $name,
            'category' => CertificateRenderer::titleCase($membership->type->name),
            'idLabel' => id_label(),
            'memberId' => (string) $membership->displayId(),
            'since' => $membership->activated_at?->format('F Y'),
            'issued' => now()->format('j F Y'),
            // One on the card, because there is no room for more. The A4 page lists all of them.
            'affiliation' => $affiliations === [] ? null : [
                'organization' => $fit($affiliations[0]['organization'], self::TEXT_WIDTH, 7, 5.5, count($name['lines']) > 1 ? 1 : 2),
                'checked' => $fit($affiliations[0]['checked'], self::TEXT_WIDTH, 5, 4.6, 2),
            ],
            'affiliations' => $affiliations,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->certificates->qrSvg(CertificateRenderer::verifyUrl((string) $membership->public_id))),
            'verifyPage' => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')).'/verify',
        ])->setPaper($format === 'a4' ? 'a4' : [0, 0, self::WIDTH * self::POINTS, self::HEIGHT * self::POINTS])->output();
    }

    public static function fileName(Membership $membership): string
    {
        return 'membership-card-'.$membership->displayId().'.pdf';
    }

    /**
     * Breaks the text into lines itself, so that the PDF engine cannot add one.
     *
     * @return array{size: float, lines: list<string>}
     */
    private function fit(Dompdf $pdf, string $text, float $millimetres, float $largest, float $smallest, int $maxLines, string $family): array
    {
        $metrics = $pdf->getFontMetrics();
        $font = $metrics->getFont($family);
        $limit = $millimetres * self::POINTS * 0.98;
        $words = preg_split('/\s+/u', trim($text)) ?: [];

        for ($size = $largest; ; $size -= 0.25) {
            $wide = fn (string $line) => $metrics->getTextWidth($line, $font, $size) > $limit;
            $lines = [''];
            foreach ($words as $word) {
                $longer = trim(end($lines).' '.$word);
                end($lines) === '' || ! $wide($longer) ? $lines[count($lines) - 1] = $longer : $lines[] = $word;
            }
            $fits = count($lines) <= $maxLines && array_filter($lines, $wide) === [];
            if ($fits || $size - 0.25 < $smallest) {
                break;
            }
        }

        if (! $fits) {
            $rest = implode(' ', array_slice($lines, $maxLines - 1));
            $lines = [...array_slice($lines, 0, $maxLines - 1), $rest];
            $lines = array_map(function (string $line) use ($wide) {
                $cut = $line;
                while (mb_strlen($cut) > 1 && $wide($cut.'…')) {
                    $cut = mb_substr($cut, 0, -1);
                }

                return $cut === $line && ! $wide($line) ? $line : rtrim($cut).'…';
            }, $lines);
        }

        return ['size' => $size, 'lines' => $lines];
    }
}
