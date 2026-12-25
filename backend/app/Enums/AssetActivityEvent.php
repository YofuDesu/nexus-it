<?php

namespace App\Enums;

enum AssetActivityEvent: string
{
    case Registered = 'registered';
    case DetailsUpdated = 'details_updated';
    case Assigned = 'assigned';
    case Returned = 'returned';
    case SharedDeployed = 'shared_deployed';
    case SharedWithdrawn = 'shared_withdrawn';
    case Transferred = 'transferred';
    case MaintenanceStarted = 'maintenance_started';
    case MaintenanceCompleted = 'maintenance_completed';
    case TicketLinked = 'ticket_linked';
    case TicketUnlinked = 'ticket_unlinked';
    case Retired = 'retired';
}
