<?php

namespace App\Http\Requests\Admin;

use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageTicketServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff) {
            return false;
        }

        return $staff->isAdministrator()
            || LegacyOption::query()
                ->where('name', 'staff_members_save_tickets_predefined_replies')
                ->where('value', '1')
                ->exists();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer', Rule::exists('legacy.services', 'serviceid')],
            'name' => ['required', 'string', 'max:50'],
            'ticket_area' => ['nullable', 'boolean'],
        ];
    }
}
