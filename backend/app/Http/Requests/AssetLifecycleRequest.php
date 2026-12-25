<?php

namespace App\Http\Requests;

use App\Enums\MaintenanceKind;
use App\Enums\MaintenanceOutcome;
use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssetLifecycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $asset = $this->route('asset');
        if (! $asset instanceof Asset) {
            return false;
        }

        if (in_array($this->route()->getActionMethod(), ['update', 'complete'], true)
            && $this->input('outcome') !== MaintenanceOutcome::Unrepairable->value) {
            return $this->user()->can('serviceAsset', $asset);
        }

        return $this->user()->can('manageLifecycle', $asset);
    }

    public function rules(): array
    {
        $action = $this->route()->getActionMethod();
        $admin = $this->user()->role?->slug === 'administrator';
        $rules = ['revision' => ['required', 'integer', 'min:0']];
        $text = ['required', 'string', 'max:5000'];
        $reason = ['required', 'string', 'max:255'];
        $id = ['required', 'integer', 'min:1'];

        if ($admin && in_array($action, ['start', 'update', 'complete'], true)) {
            $rules['cost'] = ['nullable', 'numeric', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'];
        }

        if ($admin && in_array($action, ['start', 'update'], true)) {
            $rules['ticket_id'] = ['sometimes', ...$id];
        }

        if ($action === 'start') {
            $rules['technician_id'] = $id;
            $rules['kind'] = ['required', 'string', Rule::enum(MaintenanceKind::class)];
            $rules['issue'] = $text;
        }

        if ($action === 'update') {
            $rules['work_performed'] = ['sometimes', ...$text];
            if ($admin) {
                $rules['technician_id'] = ['sometimes', ...$id];
            }
        }

        if ($action === 'complete') {
            $rules['work_performed'] = $text;
            $rules['outcome'] = ['required', 'string', Rule::enum(MaintenanceOutcome::class)];
            if ($this->input('outcome') === MaintenanceOutcome::Unrepairable->value) {
                $rules['retirement_reason'] = $reason;
            } else {
                $rules['condition'] = ['required', 'string', Rule::in(['good', 'fair'])];
            }
        }

        if ($action === 'retire') {
            $rules['retirement_reason'] = $reason;
        }

        if (in_array($action, ['deploy', 'withdraw'], true)) {
            $rules['from_location_id'] = $id;
            if ($this->has('to_location_id')) {
                $rules['to_location_id'] = $id;
                $rules['reason'] = $reason;
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $allowed = array_keys($this->rules());
            foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                $validator->errors()->add($key, 'This field is not allowed for this operation.');
            }
            if ($this->route()->getActionMethod() === 'update'
                && ! $this->hasAny(['technician_id', 'work_performed', 'cost', 'ticket_id'])) {
                $validator->errors()->add('maintenance', 'Supply at least one change.');
            }
        }];
    }
}
