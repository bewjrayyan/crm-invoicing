<?php

namespace App\Http\Requests\Admin;

use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageLeadStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff) {
            return false;
        }

        return $staff->isAdministrator() || LegacyOption::query()
            ->where('name', 'staff_members_create_inline_lead_status')->where('value', '1')->exists();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer', Rule::exists('legacy.leads_status', 'id')],
            'name' => ['required', 'string', 'max:50'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'statusorder' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'inline' => ['nullable', 'boolean'],
        ];
    }
}
