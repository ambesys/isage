<?php

namespace Modules\Verification\Enums;

use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalCertification;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Models\ProfileLink;
use Modules\Publications\Models\PublicationClaim;

/**
 * One specific assertion each (docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §5.1).
 */
enum ClaimType: string
{
    case EmailDomain = 'email_domain';
    case OrcidControl = 'orcid_control';
    case Affiliation = 'affiliation';
    case Appointment = 'appointment';
    case Degree = 'degree';
    case ProfessionalCert = 'professional_cert';
    case Authorship = 'authorship';
    case OrgExistence = 'org_existence';
    case OrgRepresentativeAuthority = 'org_representative_authority';
    case JournalIssn = 'journal_issn';
    case PublisherIdentity = 'publisher_identity';

    public function level(): string
    {
        return match ($this) {
            self::OrcidControl => '1',
            self::EmailDomain, self::Affiliation => '2',
            self::Appointment, self::Degree, self::ProfessionalCert => '3',
            self::Authorship => 'A',
            default => 'O',
        };
    }

    public function requestKind(): string
    {
        return match ($this) {
            self::OrcidControl => 'identity_link',
            self::EmailDomain, self::Affiliation => 'affiliation',
            self::Appointment, self::Degree, self::ProfessionalCert => 'credential',
            self::Authorship => 'authorship',
            self::JournalIssn => 'journal',
            self::PublisherIdentity => 'publisher',
            default => 'organization',
        };
    }

    /** @return class-string|null */
    public function claimableModel(): ?string
    {
        return match ($this) {
            self::EmailDomain, self::Affiliation => OrganizationAffiliation::class,
            self::Appointment => ProfessionalExperience::class,
            self::Degree => AcademicQualification::class,
            self::ProfessionalCert => ProfessionalCertification::class,
            self::Authorship => PublicationClaim::class,
            self::OrcidControl => ProfileLink::class,
            self::OrgExistence, self::OrgRepresentativeAuthority => Organization::class,
            default => null,
        };
    }

    /** Profile section the claim attaches to (for badges). */
    public function profileSection(): ?string
    {
        return match ($this) {
            self::EmailDomain, self::Affiliation => 'affiliations',
            self::Appointment => 'experience',
            self::Degree => 'qualifications',
            self::ProfessionalCert => 'certifications',
            self::Authorship => 'publications',
            self::OrcidControl => 'links',
            default => null,
        };
    }

    /**
     * Claim types a member can submit with documents for staff review.
     *
     * @return array<int, self>
     */
    public static function documentTypes(): array
    {
        return [self::Affiliation, self::Appointment, self::Degree, self::ProfessionalCert, self::Authorship];
    }

    public function label(): string
    {
        return match ($this) {
            self::EmailDomain => 'Work e-mail at the organization',
            self::OrcidControl => 'ORCID iD',
            self::Affiliation => 'Affiliation',
            self::Appointment => 'Appointment or position',
            self::Degree => 'Degree',
            self::ProfessionalCert => 'Professional certification',
            self::Authorship => 'Author of a publication',
            self::OrgExistence => 'Organization exists',
            self::OrgRepresentativeAuthority => 'Authority to represent the organization',
            self::JournalIssn => 'Journal ISSN',
            self::PublisherIdentity => 'Publisher identity',
        };
    }

    /** Text of the badge shown next to the verified item only. */
    public function badge(string $method, string $date, ?string $domain = null): string
    {
        $brand = (string) brand('name');

        return match ($this) {
            self::EmailDomain => ($domain ? "Email at {$domain} confirmed" : 'Work e-mail confirmed')." · {$date}",
            self::Affiliation => 'Affiliation confirmed · '.($method === 'rep_confirmation' ? 'confirmed by the organization' : "reviewed by {$brand} staff")." · {$date}",
            self::Appointment => "Appointment reviewed by {$brand} staff · {$date}",
            self::Degree => "Degree reviewed by {$brand} staff · {$date}",
            self::ProfessionalCert => "Certification reviewed by {$brand} staff · {$date}",
            self::Authorship => "Authorship reviewed by {$brand} staff · {$date}",
            self::OrcidControl => "ORCID iD authenticated · {$date}",
            self::OrgExistence, self::OrgRepresentativeAuthority => 'Verified organization',
            self::JournalIssn => 'Verified journal profile (ISSN confirmed)',
            self::PublisherIdentity => 'Verified publisher',
        };
    }
}
