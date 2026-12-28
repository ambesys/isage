<?php

namespace Modules\Membership\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Platform\Services\BrandImages;
use Modules\Shared\Contracts\MemberCardDetails;

/**
 * The membership card (PRD, "iSage membership card"): front and back,
 * in card size or side by side on an A4 page to print, cut out and fold. Always made new from current
 * data and never stored. It is not proof of identity and must never look like,
 * or be called, an official document.
 */
class MembershipCard
{
    public const FORMATS = ['card', 'a4'];

    /** Bank card size in mm. */
    private const WIDTH = 85.6;

    private const HEIGHT = 54.0;

    /** The most affiliations listed on the back. */
    private const LISTED = 3;

    private const TICK = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20"><path d="M3 11 L8 16 L17 4" fill="none" stroke="%s" stroke-width="3"/></svg>';

    private const POINTS = 72 / 25.4;

    public function __construct(private BrandImages $images, private CertificateRenderer $certificates, private MemberCardDetails $details) {}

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

        $printed = (string) CertificateName::forMembership($membership);
        // An affiliation that only a work e-mail supports is named as that, never as confirmed.
        $front = $affiliations[0] ?? null;

        return $pdf->loadView('membership::card.pdf', [
            'a4' => $format === 'a4',
            'brandName' => (string) brand('name'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'paper' => CertificateArt::PAPER,
            'logo' => $this->images->dataUri('logo_dark'),
            'tick' => 'data:image/svg+xml;base64,'.base64_encode(sprintf(self::TICK, brand('primary_color'))),
            'photo' => $photo !== null ? 'data:image/jpeg;base64,'.base64_encode($photo) : null,
            'initials' => self::initials($printed),
            'name' => $fit($printed, 52, 15, 8, 2, 'certificate display'),
            'category' => CertificateRenderer::titleCase($membership->type->name),
            'idLabel' => id_label(),
            'memberId' => (string) $membership->displayId(),
            'since' => $membership->activated_at?->format('M Y'),
            'issued' => now()->format('j M Y'),
            'affiliation' => $front === null ? null : $fit(($front['email_only'] ? 'Work e-mail: ' : 'Affiliation: ').$front['organization'], 48, 6.5, 3.5, 2),
            'affiliations' => array_map(fn (array $row) => [
                'organization' => $fit($row['organization'], 75, count($affiliations) > 2 ? 6 : 6.5, 3.5, 2),
                'checked' => $row['checked'],
            ], array_slice($affiliations, 0, self::LISTED)),
            'more' => max(0, count($affiliations) - self::LISTED),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->certificates->qrSvg(CertificateRenderer::verifyUrl((string) $membership->public_id))),
            'verifyPage' => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')).'/verify',
            'society' => $fit(implode(' · ', array_filter([(string) brand('formal_name'), (string) settings('contact.public_email')])), 75, 5.5, 3.5, 1),
        ])->setPaper($format === 'a4' ? 'a4' : [0, 0, self::WIDTH * self::POINTS, self::HEIGHT * self::POINTS])->output();
    }

    /** The first letters of the first and the last name, for a card without a photo. */
    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), $words);

        return $letters[0].(count($letters) > 1 ? end($letters) : '');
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
                if (! $wide($line)) {
                    return $line;
                }
                $cut = $line;
                while (mb_strlen($cut) > 1 && $wide($cut.'…')) {
                    $cut = mb_substr($cut, 0, -1);
                }

                return rtrim($cut).'…';
            }, $lines);
        }

        return ['size' => $size, 'lines' => $lines];
    }
}
