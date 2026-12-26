<?php

namespace Modules\Organizations\Ror;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\Slugs;

/**
 * Finds the page of an institution in ROR, or makes an unclaimed one the first
 * time a member picks it. An unclaimed page has no representatives, no
 * membership and no public ID, and search engines are told not to index it.
 */
class OrganizationFromRor
{
    public function __construct(
        private readonly RorDirectory $directory,
        private readonly Slugs $slugs,
        private readonly Audit $audit,
    ) {}

    /** Null when the ROR ID is unknown or retired, or its page is not public. */
    public function handle(string $rorId): ?Organization
    {
        $existing = $this->holder($rorId);
        if ($existing === null) {
            $record = $this->directory->find($rorId);
            if ($record === null || $record->status !== 'active' || $record->country_code === null) {
                return null;
            }

            try {
                $existing = $this->create($record);
            } catch (UniqueConstraintViolationException $e) {
                // Someone else picked it at the same moment.
                $existing = $this->holder($rorId) ?? throw $e;
            }
        }

        return ! $existing->trashed() && $existing->isPublic() ? $existing : null;
    }

    private function holder(string $rorId): ?Organization
    {
        $id = LinkedIdentifier::holderOf('ror', $rorId)?->organization_id;

        return $id ? Organization::withTrashed()->find($id) : null;
    }

    private function create(RorRecord $record): Organization
    {
        return DB::transaction(function () use ($record) {
            $values = RorFields::of($record);
            $organization = Organization::query()->create($values + [
                'slug' => $this->slugs->unique($values['official_name'], fn (string $slug) => Organization::withTrashed()->where('slug', $slug)->exists(), 80),
                'organization_type_id' => OrganizationType::query()->where('code', $this->typeCode($record))->valueOrFail('id'),
                'status' => OrganizationStatus::Active,
                'verification_status' => 'unverified',
                'created_via' => 'ror_import',
                'ror_values' => $values,
            ]);

            LinkedIdentifier::query()->create([
                'organization_id' => $organization->id,
                'type' => 'ror',
                'value' => $record->ror_id,
                'status' => 'imported',
                'source' => 'registry',
                'exclusive_key' => LinkedIdentifier::exclusiveKey('ror', $record->ror_id),
            ]);

            $this->audit->record('organization.created_from_ror', $organization, ['ror' => $record->ror_id]);

            return $organization;
        });
    }

    /** ROR's types are broad, so this stays broad too. */
    private function typeCode(RorRecord $record): string
    {
        return match (true) {
            in_array('education', $record->types, true) => 'educational_organization',
            in_array('facility', $record->types, true) => 'research_organization',
            in_array('company', $record->types, true) => 'company',
            default => 'other',
        };
    }
}
