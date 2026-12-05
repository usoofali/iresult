<?php

namespace App\Enums;

enum PinStatus: string
{
    case Active = 'active';
    case Used = 'used';
    case Revoked = 'revoked';
}
