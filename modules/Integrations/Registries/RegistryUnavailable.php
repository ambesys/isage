<?php

namespace Modules\Integrations\Registries;

use RuntimeException;

/** The registry is switched off, busy or down. This never means "not found". */
final class RegistryUnavailable extends RuntimeException {}
