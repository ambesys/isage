<?php

namespace Modules\Search\Support;

use Modules\Integrations\Models\SubjectArea;

/** One icon for each broad field of the subject list. Decoration only: the name is always next to it. */
final class SubjectIcon
{
    private const FIELDS = [
        'fields/11' => 'plant-2',
        'fields/12' => 'palette',
        'fields/13' => 'dna-2',
        'fields/14' => 'briefcase',
        'fields/15' => 'flask-2',
        'fields/16' => 'flask',
        'fields/17' => 'device-desktop-code',
        'fields/18' => 'git-branch',
        'fields/19' => 'mountain',
        'fields/20' => 'chart-line',
        'fields/21' => 'bolt',
        'fields/22' => 'settings-2',
        'fields/23' => 'leaf',
        'fields/24' => 'virus',
        'fields/25' => 'cube',
        'fields/26' => 'math-function',
        'fields/27' => 'stethoscope',
        'fields/28' => 'brain',
        'fields/29' => 'nurse',
        'fields/30' => 'pill',
        'fields/31' => 'atom-2',
        'fields/32' => 'bulb',
        'fields/33' => 'users-group',
        'fields/34' => 'paw',
        'fields/35' => 'dental',
        'fields/36' => 'heartbeat',
    ];

    /** A narrower subject has the icon of its field. */
    public static function for(SubjectArea $subject): string
    {
        $field = $subject;
        while ($field !== null && $field->level > SubjectArea::FIELD) {
            $field = $field->parent;
        }

        return self::FIELDS[$field->source_record_id ?? ''] ?? 'books';
    }
}
