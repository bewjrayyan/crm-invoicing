<?php

namespace App\Http\Requests\Admin;

use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;

final class ManageKnowledgeBaseGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');

        return $staff instanceof Staff && $staff->canPerform($this->route('knowledgeBaseGroup') instanceof KnowledgeBaseGroup ? 'edit' : 'create', 'knowledge_base');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:65535'],
            'group_slug' => [$this->route('knowledgeBaseGroup') ? 'required' : 'nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:65535'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'group_order' => ['required', 'integer', 'min:0'],
            'disabled' => ['sometimes', 'boolean'],
        ];
    }
}
