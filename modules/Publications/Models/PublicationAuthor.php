<?php

namespace Modules\Publications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A name in the author list, as the registry gives it.
 *
 * @property int $id
 * @property int $publication_id
 * @property int $position
 * @property string $name
 * @property string|null $orcid
 */
class PublicationAuthor extends Model
{
    public $timestamps = false;

    protected $fillable = ['publication_id', 'position', 'name', 'orcid'];
}
