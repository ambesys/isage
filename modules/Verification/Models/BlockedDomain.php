<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;

class BlockedDomain extends Model
{
    protected $table = 'email_domain_blocklist';

    protected $fillable = ['domain', 'kind'];
}
