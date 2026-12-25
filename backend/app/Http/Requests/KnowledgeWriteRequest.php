<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class KnowledgeWriteRequest extends FormRequest
{
    public function after(): array
    {
        return [function (Validator $validator) {
            $input = array_keys($this->all());
            foreach (array_diff($input, array_keys($this->rules())) as $field) {
                $validator->errors()->add((string) $field, 'This field is not allowed.');
            }

            if ($this->isMethod('patch') && ! array_diff($input, ['version'])) {
                $validator->errors()->add('changes', 'Supply at least one change.');
            }
        }];
    }
}
