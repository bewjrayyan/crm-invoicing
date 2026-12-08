<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ManageAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') instanceof Staff && $this->user('staff')->isAdministrator();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:300'],
            'message' => ['nullable', 'string', 'max:65535'],
            'showtostaff' => ['sometimes', 'boolean'],
            'showtousers' => ['sometimes', 'boolean'],
            'showname' => ['sometimes', 'boolean'],
        ];
    }
}
