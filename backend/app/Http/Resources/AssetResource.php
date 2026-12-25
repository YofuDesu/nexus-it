<?php

namespace App\Http\Resources;

use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Asset */
class AssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fields = [
            'id' => $this->id,
            'asset_tag' => $this->asset_tag,
            'name' => $this->name,
            'manufacturer' => $this->manufacturer,
            'model' => $this->model,
            'status' => $this->status->value,
            'condition' => $this->condition->value,
            'category' => $this->category->only(['id', 'name', 'slug']),
            'location' => $this->location->only(['id', 'code', 'name']),
        ];

        if ($request->user()->can('viewPrivateDetails', Asset::class)) {
            $fields += [
                'serial_number' => $this->serial_number,
                'purchase_cost' => $this->purchase_cost,
                'purchased_on' => $this->purchased_on?->toDateString(),
                'warranty_expires_on' => $this->warranty_expires_on?->toDateString(),
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ];
        }

        return $fields;
    }
}
