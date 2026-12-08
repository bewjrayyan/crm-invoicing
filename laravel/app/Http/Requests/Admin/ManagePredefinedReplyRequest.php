<?php

namespace App\Http\Requests\Admin;

use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ManagePredefinedReplyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:300'],
            'message' => ['required', 'string', 'max:65535'],
            'ticket_area' => ['nullable', 'boolean'],
        ];
    }
}
