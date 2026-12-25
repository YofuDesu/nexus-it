<?php

namespace App\Http\Requests;

use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $asset = $this->route('asset');

        return $this->isMethod('post')
            ? $this->user()->can('create', Asset::class)
            : $asset instanceof Asset && $this->user()->can('update', $asset);
    }

    protected function prepareForValidation(): void
    {
        foreach (['asset_tag', 'serial_number'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $normalized = mb_strtoupper(trim($value));
                $this->merge([$field => $normalized === '' ? null : $normalized]);
            }
        }
    }

    public function rules(): array
    {
        $create = $this->isMethod('post');
        $required = $create ? ['required'] : ['sometimes', 'required'];
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'];

        return [
            'asset_tag' => $create
                ? ['required', 'string', 'max:50', 'unique:assets,asset_tag']
                : ['missing'],
            'name' => [...$required, 'string', 'max:150'],
            'manufacturer' => [...$required, 'string', 'max:100'],
            'model' => [...$required, 'string', 'max:120'],
            'category_id' => [...$required, 'integer', 'min:1'],
            'location_id' => $create ? ['required', 'integer', 'min:1'] : ['missing'],
            'condition' => $create ? ['required', 'string', Rule::in(['good', 'fair'])] : ['missing'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'purchased_on' => $date,
            'warranty_expires_on' => $date,
            'purchase_cost' => ['nullable', 'numeric', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $fields = array_keys($this->rules());
            $input = array_keys($this->all());
            foreach (array_diff($input, $fields) as $field) {
                $validator->errors()->add($field, 'This field cannot be supplied.');
            }
            if (! array_intersect($fields, $input)) {
                $validator->errors()->add('asset', 'Supply at least one inventory field.');
            }
        }];
    }
}
