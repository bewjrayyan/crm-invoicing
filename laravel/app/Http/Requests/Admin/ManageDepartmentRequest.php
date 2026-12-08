<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');

        return $staff instanceof Staff && $staff->isAdministrator();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $departmentId = $this->integer('id') ?: null;

        return [
            'id' => ['nullable', 'integer', Rule::exists('legacy.departments', 'departmentid')],
            'name' => ['required', 'string', 'max:100'],
            'calendar_id' => ['nullable', 'string', 'max:65535'],
            'hidefromclient' => ['nullable', 'boolean'],
            'email' => [
                'nullable',
                'email:rfc',
                'max:100',
                Rule::unique('legacy.departments', 'email')->ignore($departmentId, 'departmentid'),
            ],
            'imap_username' => ['nullable', 'string', 'max:191'],
            'host' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:65535'],
            'encryption' => ['nullable', Rule::in(['', 'tls', 'ssl'])],
            'folder' => ['nullable', 'string', 'max:191'],
            'delete_after_import' => ['nullable', 'boolean'],
        ];
    }
}
