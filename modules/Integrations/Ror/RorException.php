<?php

namespace Modules\Integrations\Ror;

use Modules\Integrations\Enums\RorImportStatus;
use RuntimeException;

/** A reason to stop the import that staff can read. */
class RorException extends RuntimeException
{
    public function __construct(string $message, public readonly RorImportStatus $status = RorImportStatus::Failed)
    {
        parent::__construct($message);
    }
}
