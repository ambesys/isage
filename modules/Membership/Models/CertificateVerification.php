<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;

class CertificateVerification extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['membership_id', 'certificate_id', 'lookup_key_hash', 'via', 'result', 'ip_hash'];
}
