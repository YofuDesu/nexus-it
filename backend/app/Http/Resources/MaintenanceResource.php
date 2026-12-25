<?php

namespace App\Http\Resources;

use App\Models\Asset;
use App\Models\MaintenanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceRecord */
class MaintenanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'asset_id' => $this->asset_id,
            'asset_tag' => $this->asset->asset_tag,
            'technician' => $this->technician->only(['id', 'name']),
            'kind' => $this->kind->value,
            'issue' => $this->issue,
            'work_performed' => $this->work_performed,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'outcome' => $this->outcome?->value,
        ];

        if ($request->user()->can('viewPrivateDetails', Asset::class)) {
            $data['ticket_id'] = $this->ticket_id;
            $data['cost'] = $this->cost;
            $data['opened_by'] = $this->opened_by;
            $data['completed_by'] = $this->completed_by;
        }

        return $data;
    }
}
