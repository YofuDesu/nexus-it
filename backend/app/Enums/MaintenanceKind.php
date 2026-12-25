<?php

namespace App\Enums;

enum MaintenanceKind: string
{
    case Preventive = 'preventive';
    case Repair = 'repair';
    case Inspection = 'inspection';
}
