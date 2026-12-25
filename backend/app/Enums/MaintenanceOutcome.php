<?php

namespace App\Enums;

enum MaintenanceOutcome: string
{
    case Serviced = 'serviced';
    case Unrepairable = 'unrepairable';
}
