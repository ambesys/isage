<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $schema_org_type
 * @property array<int, string>|null $profile_sections
 */
class OrganizationType extends Model
{
    protected $fillable = ['code', 'name', 'schema_org_type', 'membership_code', 'profile_sections', 'sort_order'];

    protected function casts(): array
    {
        return ['profile_sections' => 'array'];
    }

    public function hasSection(string $section): bool
    {
        return in_array($section, $this->profile_sections ?? [], true);
    }
}
