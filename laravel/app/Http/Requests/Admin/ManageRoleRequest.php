<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ManageRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff) {
            return false;
        }

        return $staff->canPerform($this->route('role') instanceof Role ? 'edit' : 'create', 'roles');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['string', 'max:100'],
            'update_staff_permissions' => ['sometimes', 'boolean'],
        ];
    }
}
