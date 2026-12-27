<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One text of an editable page. Version 0 is the draft.
 *
 * @property string $page
 * @property int $version
 * @property array<string, string> $content
 * @property bool $legal_draft
 * @property string|null $note
 * @property int $revision
 * @property int|null $edited_by
 * @property Carbon|null $published_at
 */
class PageVersion extends Model
{
    protected $fillable = ['page', 'version', 'content', 'legal_draft', 'note', 'revision', 'edited_by', 'published_at'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'content' => 'array', 'legal_draft' => 'boolean', 'revision' => 'integer', 'published_at' => 'datetime'];
    }

    /** Stored with each consent, so that it stays tied to the exact text. */
    public function label(): string
    {
        return ($this->published_at ?? now())->format('Y-m-d').'-v'.$this->version;
    }
}
