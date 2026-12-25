<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property string $kind
 * @property string $name
 * @property string $slug
 * @property string|null $description
 */
class OrganizationDepartment extends Model
{
    use HasPublicUlid;

    public const KINDS = ['faculty' => 'Faculty', 'school' => 'School', 'department' => 'Department', 'centre' => 'Centre / Institute', 'lab' => 'Laboratory', 'program' => 'Programme'];

    protected $fillable = ['organization_id', 'parent_department_id', 'kind', 'name', 'slug', 'description'];
}
