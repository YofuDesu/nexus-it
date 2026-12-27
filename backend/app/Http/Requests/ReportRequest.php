<?php

namespace App\Http\Requests;

use App\Enums\AssetStatus;
use App\Enums\MaintenanceKind;
use App\Enums\MaintenanceOutcome;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->slug === 'administrator';
    }

    public function rules(): array
    {
        $id = ['sometimes', 'required', 'integer', 'min:1', 'max:9223372036854775807'];
        $rules = [
            'from' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before:9999-12-31'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before:9999-12-31'],
        ];
        if ($this->has('from')) {
            $rules['to'][] = 'after_or_equal:from';
        }
        if (! $this->is('api/reports/*/export')) {
            $rules['page'] = ['sometimes', 'integer', 'between:1,1000000'];
            $rules['per_page'] = ['sometimes', 'integer', 'between:1,100'];
        }

        return $rules + match ($this->route('report', 'activity')) {
            'activity' => [
                'module' => ['sometimes', 'string', 'in:ticket,asset,auth,article,knowledge_category,report'],
                'event' => ['sometimes', 'string', 'regex:/^[a-z][a-z_]{0,49}$/D'],
                'actor_id' => $id,
                'subject_id' => $id,
            ],
            'tickets' => [
                'status' => ['sometimes', 'string', Rule::enum(TicketStatus::class)],
                'priority' => ['sometimes', 'string', Rule::enum(TicketPriority::class)],
                'assigned_to' => $id,
                'requester_id' => $id,
                'category_id' => $id,
            ],
            'assets' => [
                'status' => ['sometimes', 'string', Rule::enum(AssetStatus::class)],
                'location_id' => $id,
                'category_id' => $id,
            ],
            'maintenance' => [
                'kind' => ['sometimes', 'string', Rule::enum(MaintenanceKind::class)],
                'outcome' => ['sometimes', 'string', Rule::enum(MaintenanceOutcome::class)],
                'asset_id' => $id,
                'technician_id' => $id,
            ],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (array_diff_key($this->all(), $this->rules())) {
                $validator->errors()->add('filters', 'Unsupported report parameters.');
            }
        }];
    }
}
