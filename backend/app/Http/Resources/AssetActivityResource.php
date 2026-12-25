<?php

namespace App\Http\Resources;

use App\Enums\AssetActivityEvent as Event;
use App\Models\AssetActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssetActivity */
class AssetActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = $request->user()->can('viewFullHistory', $request->route('asset'));
        $label = match ($this->event) {
            Event::Registered => 'Asset registered',
            Event::DetailsUpdated => isset($this->changes['maintenance_id'])
                ? 'Maintenance details updated' : 'Asset details updated',
            Event::Assigned => $admin ? 'Equipment issued' : 'Equipment issued to you',
            Event::Returned => 'Equipment returned',
            Event::SharedDeployed => 'Deployed for shared use',
            Event::SharedWithdrawn => 'Withdrawn from shared use',
            Event::Transferred => 'Location changed',
            Event::MaintenanceStarted => 'Maintenance started',
            Event::MaintenanceCompleted => 'Maintenance completed',
            Event::Retired => 'Equipment retired',
            Event::TicketLinked => 'Ticket linked',
            Event::TicketUnlinked => 'Ticket unlinked',
        };

        $data = [
            'id' => $this->id,
            'event' => $this->event->value,
            'label' => $label,
            'created_at' => $this->created_at,
        ];

        if ($admin) {
            $data['actor'] = $this->actor->only(['id', 'name']);
            $data['changes'] = $this->changes;
        }

        return $data;
    }
}
