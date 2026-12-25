<?php

namespace Modules\Membership\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Platform\Services\Audit;

/**
 * Edits create a new version; members whose certificate used an older version
 * are offered a new certificate. The disclaimer is mandatory, and the body may
 * not present membership as a credential.
 */
class SaveCertificateTemplate
{
    private const FORBIDDEN_CLAIMS = '/\b(certif(y|ies|ied)|accredit(s|ed)?|qualified|licensed|endorsed)\b/i';

    public function __construct(private readonly Audit $audit) {}

    /** @param array{name: string, body_text: string, disclaimer_text: string} $data */
    public function update(CertificateTemplate $template, array $data, int $actorUserId): CertificateTemplate
    {
        $this->validate($data);

        DB::transaction(function () use ($template, $data, $actorUserId) {
            $template->forceFill([
                'name' => $data['name'],
                'body_text' => $data['body_text'],
                'disclaimer_text' => $data['disclaimer_text'],
                'version' => $template->version + 1,
            ])->save();

            $this->audit->record('certificate_template.updated', $template, ['version' => $template->version], $actorUserId, 'admin');
        });

        return $template;
    }

    public function activate(CertificateTemplate $template, int $actorUserId): void
    {
        DB::transaction(function () use ($template, $actorUserId) {
            CertificateTemplate::query()->where('holder_type', $template->holder_type)->update(['is_active' => false]);
            $template->forceFill(['is_active' => true])->save();
            $this->audit->record('certificate_template.activated', $template, [], $actorUserId, 'admin');
        });
    }

    /** @param array{name: string, body_text: string, disclaimer_text: string} $data */
    private function validate(array $data): void
    {
        $errors = [];

        foreach (['body_text', 'disclaimer_text'] as $field) {
            preg_match_all('/\{[^}]*\}/', $data[$field], $m);
            $unknown = array_diff($m[0], CertificateTemplate::PLACEHOLDERS);
            if ($unknown !== []) {
                $errors[$field] = 'Unknown placeholder(s): '.implode(', ', $unknown).'. Allowed: '.implode(' ', CertificateTemplate::PLACEHOLDERS);
            }
        }

        if (preg_match(self::FORBIDDEN_CLAIMS, $data['body_text'])) {
            $errors['body_text'] = 'The certificate must say "member of". Words such as certified, accredited, qualified, licensed or endorsed are not allowed.';
        }

        if (mb_strlen(trim($data['disclaimer_text'])) < 80 || ! str_contains($data['disclaimer_text'], '{brand}')) {
            $errors['disclaimer_text'] = 'The disclaimer is mandatory: at least 80 characters and it must name the platform ({brand}).';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
