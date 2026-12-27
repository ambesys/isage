<?php

namespace Modules\Platform\Enums;

enum ScanResult: string
{
    case Off = 'off';                 // no scanner is set up
    case Clean = 'clean';
    case Infected = 'infected';
    case Unavailable = 'unavailable'; // set up, but gave no answer: try again later
}
