<?php

namespace Modules\Membership\Enums;

enum CertificateStatus: string
{
    case Valid = 'valid';
    case Superseded = 'superseded';
    case Revoked = 'revoked';
}
