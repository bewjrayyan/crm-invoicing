<?php

namespace App\Http\Requests\Admin;

use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff) {
            return false;
        }

        return $staff->isAdministrator()
            || LegacyOption::query()
                ->where('name', 'staff_members_create_inline_expense_categories')
                ->where('value', '1')
                ->exists();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer', Rule::exists('legacy.expenses_categories', 'id')],
            'name' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:65535'],
        ];
    }
}
