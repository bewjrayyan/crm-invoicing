<?php

namespace App\Http\Requests\Admin;

use App\Models\KnowledgeBaseArticle;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageKnowledgeBaseArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');

        return $staff instanceof Staff && $staff->canPerform(
            $this->route('knowledgeBaseArticle') instanceof KnowledgeBaseArticle ? 'edit' : 'create',
            'knowledge_base',
        );
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:65535'],
            'slug' => [$this->route('knowledgeBaseArticle') ? 'required' : 'nullable', 'string', 'max:65535'],
            'articlegroup' => ['required', 'integer', Rule::exists('legacy.knowledge_base_groups', 'groupid')],
            'description' => ['nullable', 'string', 'max:65535'],
            'staff_article' => ['sometimes', 'boolean'],
            'disabled' => ['sometimes', 'boolean'],
        ];
    }
}
