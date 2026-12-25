<?php

namespace App\Enums;

enum AssetCondition: string
{
    case Good = 'good';
    case Fair = 'fair';
    case Damaged = 'damaged';
    case Unusable = 'unusable';
}
