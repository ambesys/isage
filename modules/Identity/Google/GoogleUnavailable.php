<?php

namespace Modules\Identity\Google;

use RuntimeException;

/** Google did not answer, or its answer cannot be trusted. */
class GoogleUnavailable extends RuntimeException {}
