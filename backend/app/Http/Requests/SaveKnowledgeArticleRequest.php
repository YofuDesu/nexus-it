<?php

namespace App\Http\Requests;

use App\Models\KnowledgeArticle;

class SaveKnowledgeArticleRequest extends KnowledgeWriteRequest
{
    public function authorize(): bool
    {
        $article = $this->route('article');

        return $article instanceof KnowledgeArticle
            ? $this->user()->can('update', $article)
            : $this->user()->can('create', KnowledgeArticle::class);
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];
        $rules = [
            'title' => [...$required, 'string', 'max:180'],
            'summary' => [...$required, 'string', 'max:500'],
            'body' => [...$required, 'string', 'max:50000'],
            'category_id' => [...$required, 'integer', 'min:1'],
        ];

        if ($this->isMethod('patch')) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }
}
