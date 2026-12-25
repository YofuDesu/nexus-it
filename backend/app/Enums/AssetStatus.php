<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Available = 'available';
    case Assigned = 'assigned';
    case Shared = 'shared';
    case Maintenance = 'maintenance';
    case Retired = 'retired';
}
