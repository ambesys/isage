<?php

namespace Modules\Membership\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Modules\Identity\Support\PrintableName;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Platform\Services\BrandImages;
use Modules\Shared\Contracts\MemberCardDetails;

/**
 * The membership card (PRD, "iSage membership card"): front and back,
 * in card size or side by side on an A4 page to print, cut out and fold, or the front as a
 * picture for a phone. Always made new from current
 * data and never stored. It is not proof of identity and must never look like,
 * or be called, an official document.
 */
class MembershipCard
{
    public const FORMATS = ['card', 'a4', 'phone'];

    /** Bank card size in mm. */
    private const WIDTH = 85.6;

    private const HEIGHT = 54.0;

    /** Smallest text in pt, so that a printed card stays readable. */
    private const SMALLEST = 6.0;

    /** The most affiliations listed on the back. */
    private const LISTED = 3;

    /** The white square with the QR code, in mm. The margin inside it stays empty, so that cameras find the code. */
    private const QR = ['x' => 63.7, 'y' => 32.0, 'edge' => 16.9, 'margin' => 1.7];

    private const TICK = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20"><path d="M3 11 L8 16 L17 4" fill="none" stroke="%s" stroke-width="3"/></svg>';

    private const POINTS = 72 / 25.4;

    public function __construct(private BrandImages $images, private CertificateRenderer $certificates, private MemberCardDetails $details, private CardPicture $picture) {}

    /** Only for an active individual membership with a name the PDF engine can print. */
    public static function available(Membership $membership): bool
    {
        return $membership->isIndividual() && $membership->status === MembershipStatus::Active
            && $membership->public_id !== null && CertificateName::forMembership($membership) !== null;
    }

    /** The PDF for `card` and `a4`, or the PNG of the front for `phone`. */
    public function render(Membership $membership, string $format, bool $withPhoto): string
    {
        $pdf = Pdf::setOption(['fontDir' => resource_path('fonts/certificate'), 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);
        $pdf->getDomPDF()->getFontMetrics()->loadFontFamilies();
        $photo = $withPhoto ? $this->details->photo((int) $membership->user_id) : null;
        $card = $this->contents($membership, $pdf->getDomPDF());

        if ($format === 'phone') {
            return $this->picture->draw($card, $photo, $this->images->dataUri('mark'));
        }

        return $pdf->loadView('membership::card.pdf', $card + [
            'a4' => $format === 'a4',
            'paper' => CertificateArt::PAPER,
            'logo' => $this->images->dataUri('logo_dark'),
            'tick' => 'data:image/svg+xml;base64,'.base64_encode(sprintf(self::TICK, brand('primary_color'))),
            'photo' => $photo !== null ? 'data:image/jpeg;base64,'.base64_encode($photo) : null,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->certificates->qrSvg($card['verifyUrl'])),
        ])->setPaper($format === 'a4' ? 'a4' : [0, 0, self::WIDTH * self::POINTS, self::HEIGHT * self::POINTS])->output();
    }

    /**
     * What the card says, with every text already broken into lines that fit.
     *
     * @return array<string, mixed>
     */
    private function contents(Membership $membership, Dompdf $pdf): array
    {
        $all = $this->details->affiliations((int) $membership->user_id);
        // The fonts have no letters for some scripts; those are only counted.
        $printable = array_values(array_filter($all, fn (array $row) => PrintableName::check($row['organization'])));
        $listed = $this->listed($pdf, $printable);
        $front = $printable[0] ?? null;
        $printed = (string) CertificateName::forMembership($membership);
        $name = $this->fit($pdf, $printed, 52, 17, 9, 2, 'certificate display');

        return [
            'brandName' => (string) brand('name'),
            'primary' => (string) brand('primary_color'),
            'accent' => (string) brand('accent_color'),
            'initials' => self::initials((string) CertificateName::withoutTitle($membership)),
            'name' => $name,
            'category' => CertificateRenderer::titleCase($membership->type->name),
            'idLabel' => id_label(),
            'memberId' => (string) $membership->displayId(),
            'since' => $membership->activated_at?->format('M Y'),
            'issued' => now()->format('j M Y'),
            // An affiliation that only a work e-mail supports is named as that, never as confirmed.
            'affiliation' => $front === null ? null : $this->fit($pdf, ($front['email_only'] ? 'Work e-mail: ' : 'Affiliation: ').$front['organization'], 48, 7, self::SMALLEST, count($name['lines']) > 1 ? 1 : 2),
            'affiliations' => $listed,
            'more' => count($all) - count($listed),
            'qrBox' => self::QR,
            'verifyUrl' => CertificateRenderer::verifyUrl((string) $membership->public_id),
            'check' => $this->fit($pdf, 'Current status: '.preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')).'/verify · '.settings('contact.public_email'), 75, 7, self::SMALLEST, 1),
            'society' => $this->fit($pdf, (string) (brand('formal_name') ?: brand('name')), 75, 7, self::SMALLEST, 1),
            'watermark' => app()->isProduction() ? null : 'STAGING · NOT VALID',
        ];
    }

    /**
     * Up to three affiliations in full. A very long name takes more lines, so fewer fit.
     *
     * @param  list<array{organization: string, checked: string, email_only: bool}>  $rows
     * @return list<array{organization: array{size: float, lines: list<string>}, checked: string}>
     */
    private function listed(Dompdf $pdf, array $rows): array
    {
        $listed = [];
        $used = 0;
        foreach (array_slice($rows, 0, self::LISTED) as $row) {
            $lines = 2;
            do {
                $name = $this->fit($pdf, $row['organization'], 75, 6.5, self::SMALLEST, $lines);
            } while (str_ends_with((string) end($name['lines']), '…') && ++$lines <= 6);
            $used += count($name['lines']);
            if ($used > 6) {
                break;
            }
            $listed[] = ['organization' => $name, 'checked' => $row['checked']];
        }

        return $listed;
    }

    /** The first letters of the first and the last name, for a card without a photo. */
    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), $words);

        return $letters[0].(count($letters) > 1 ? end($letters) : '');
    }

    public static function fileName(Membership $membership, string $format): string
    {
        return 'membership-card-'.$membership->displayId().($format === 'phone' ? '.png' : '.pdf');
    }

    /**
     * Breaks the text into lines itself, so that the PDF engine cannot add one.
     *
     * @return array{size: float, lines: list<string>}
     */
    private function fit(Dompdf $pdf, string $text, float $millimetres, float $largest, float $smallest, int $maxLines, string $family = 'certificate text'): array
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
