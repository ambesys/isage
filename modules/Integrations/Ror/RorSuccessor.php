<?php

namespace Modules\Integrations\Ror;

/** What ROR says replaces a retired record. */
final readonly class RorSuccessor
{
    /**
     * @param  string|null  $id  the one active record that replaces it, if that is certain
     * @param  array<int, string>  $candidates  the choices when there are several
     */
    public function __construct(public ?string $id = null, public array $candidates = []) {}
}
