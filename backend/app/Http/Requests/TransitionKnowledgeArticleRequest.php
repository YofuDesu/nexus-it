<?php

namespace App\Http\Requests;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeArticle;
use Illuminate\Validation\Rule;

class TransitionKnowledgeArticleRequest extends KnowledgeWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', KnowledgeArticle::class);
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::enum(KnowledgeStatus::class)],
        ];
    }
}
