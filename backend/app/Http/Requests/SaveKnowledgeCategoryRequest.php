<?php

namespace App\Http\Requests;

use App\Models\KnowledgeArticle;

class SaveKnowledgeCategoryRequest extends KnowledgeWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', KnowledgeArticle::class);
    }

    public function rules(): array
    {
        if ($this->isMethod('post')) {
            return [
                'name' => ['required', 'string', 'max:100'],
                'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            ];
        }

        return [
            'version' => ['required', 'integer', 'min:1'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
