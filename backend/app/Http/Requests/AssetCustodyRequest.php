<?php

namespace App\Http\Requests;

use App\Enums\AssetCondition;
use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssetCustodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $asset = $this->route('asset');

        return $asset instanceof Asset && $this->user()->can('manageCustody', $asset);
    }

    public function rules(): array
    {
        $operation = $this->route('operation');
        $id = ['required', 'integer', 'min:1'];
        $moving = $operation === 'transfers' || $this->has('to_location_id');
        $rules = [
            'revision' => ['required', 'integer', 'min:0'],
            'from_location_id' => $id,
        ];

        if ($moving) {
            $rules['to_location_id'] = $id;
            $rules['reason'] = ['required', 'string', 'max:255'];
        }

        if (in_array($operation, ['assignments', 'handovers'], true)) {
            $rules['user_id'] = $id;
            $rules['due_on'] = ['nullable', 'date_format:Y-m-d'];
        }

        if (in_array($operation, ['returns', 'handovers'], true)) {
            $rules['assignment_id'] = $id;
            $rules['condition_in'] = ['required', 'string', $operation === 'handovers'
                ? Rule::in(['good', 'fair'])
                : Rule::enum(AssetCondition::class)];
        }

        if ($operation === 'returns' && in_array($this->input('condition_in'), ['damaged', 'unusable'], true)) {
            $rules['technician_id'] = $id;
            $rules['issue'] = ['required', 'string', 'max:5000'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $key) {
                $validator->errors()->add($key, 'This field is not allowed for this operation.');
            }
        }];
    }
}
