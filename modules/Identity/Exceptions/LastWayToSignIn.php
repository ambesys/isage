<?php

namespace Modules\Identity\Exceptions;

use Illuminate\Validation\ValidationException;

/** A member without a password tried to end the only connection they sign in with. */
class LastWayToSignIn extends ValidationException {}
