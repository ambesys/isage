<?php

namespace Modules\Integrations\Enums;

enum RorImportStatus: string
{
    case Running = 'running';
    case NoChange = 'no_change';
    case Imported = 'imported';
    case Failed = 'failed';
    case BlockedSchema = 'blocked_schema';
    case RolledBack = 'rolled_back';

    public function isProblem(): bool
    {
        return $this === self::Failed || $this === self::BlockedSchema;
    }
}
