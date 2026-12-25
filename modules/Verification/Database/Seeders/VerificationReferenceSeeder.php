<?php

namespace Modules\Verification\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Verification\Models\BlockedDomain;
use Modules\Verification\Models\ReasonCode;

/**
 * Reason codes (admin-editable afterwards) and the freemail list that can
 * never prove an affiliation. Idempotent.
 */
class VerificationReferenceSeeder extends Seeder
{
    /** code => [applies_to, label, member message] */
    public const REASONS = [
        'insufficient_evidence' => ['reject', 'Evidence does not show the claim', 'The documents provided do not show the information you asked us to confirm.'],
        'document_unreadable' => ['reject', 'Document unreadable or incomplete', 'We could not read the document, or part of it was missing.'],
        'name_mismatch' => ['reject', 'Name on document does not match', 'The name on the document does not match the name on your account.'],
        'organization_unverifiable' => ['reject', 'Organization could not be verified', 'We could not confirm that the organization exists or that its details are correct.'],
        'no_authority' => ['reject', 'Authority to represent not shown', 'The documents do not show that you are authorised to represent this organization.'],
        'duplicate' => ['reject', 'Duplicate request', 'This information is already covered by another request.'],
        'need_document' => ['request_info', 'Need a supporting document', 'Please upload a document that shows this information, such as a letter or official record.'],
        'need_clearer_copy' => ['request_info', 'Need a clearer copy', 'Please upload a clearer or complete copy of the document.'],
        'need_official_email' => ['request_info', 'Need confirmation from an official address', 'Please confirm a work e-mail address at the organization, or upload a letter on official letterhead.'],
        'affiliation_ended' => ['revoke', 'Affiliation has ended', 'Our records show this affiliation has ended.'],
        'fraudulent_evidence' => ['revoke', 'Evidence found to be false', 'The evidence for this claim was found to be false or altered.'],
        'complaint_upheld' => ['revoke', 'Complaint upheld', 'A complaint about this claim was reviewed and upheld.'],
    ];

    public const FREEMAIL = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.in', 'yahoo.co.uk', 'ymail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
        'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.de', 'gmx.net', 'web.de', 'mail.com',
        'yandex.com', 'yandex.ru', 'mail.ru', 'qq.com', '163.com', '126.com', 'sina.com', 'zoho.com', 'rediffmail.com', 'tutanota.com',
        'fastmail.com', 'hey.com', 'naver.com', 'daum.net', 'seznam.cz', 'libero.it', 'orange.fr', 'free.fr', 'laposte.net', 't-online.de',
        'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com',
    ];

    public function run(): void
    {
        foreach (self::REASONS as $code => [$appliesTo, $label, $message]) {
            ReasonCode::query()->firstOrCreate(['code' => $code], ['applies_to' => $appliesTo, 'label' => $label, 'member_message' => $message, 'is_active' => true]);
        }

        $disposable = ['mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com'];
        foreach (self::FREEMAIL as $domain) {
            BlockedDomain::query()->firstOrCreate(['domain' => $domain], ['kind' => in_array($domain, $disposable, true) ? 'disposable' : 'freemail']);
        }
    }
}
