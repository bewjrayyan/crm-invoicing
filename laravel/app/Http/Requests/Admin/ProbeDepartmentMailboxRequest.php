<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProbeDepartmentMailboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');

        return $staff instanceof Staff && $staff->isAdministrator();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'departmentid' => ['nullable', 'integer', Rule::exists('legacy.departments', 'departmentid')],
            'email' => ['required_without:username', 'nullable', 'email:rfc', 'max:100'],
            'username' => ['required_without:email', 'nullable', 'string', 'max:191'],
            'host' => ['required', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:65535'],
            'encryption' => ['nullable', Rule::in(['', 'tls', 'ssl'])],
            'folder' => ['nullable', 'string', 'max:191'],
        ];
    }
}
