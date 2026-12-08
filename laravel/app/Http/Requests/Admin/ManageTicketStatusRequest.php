<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageTicketStatusRequest extends FormRequest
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
            'id' => ['nullable', 'integer', Rule::exists('legacy.tickets_status', 'ticketstatusid')],
            'name' => ['required', 'string', 'max:50'],
            'statuscolor' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'statusorder' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
