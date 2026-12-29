<?php

namespace Modules\Identity\Contracts;

use Illuminate\Http\Request;

/** A sign-in elsewhere that a visitor just completed. Tag it "sign-up-proofs": whoever has one can join without a password. */
interface SignUpProof
{
    public function isProven(Request $request): bool;
}
