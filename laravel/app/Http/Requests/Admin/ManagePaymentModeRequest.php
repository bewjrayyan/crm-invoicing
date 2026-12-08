<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManagePaymentModeRequest extends FormRequest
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
            'paymentmodeid' => ['nullable', 'integer', Rule::exists('legacy.payment_modes', 'id')],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:65535'],
            'active' => ['nullable', 'boolean'],
            'show_on_pdf' => ['nullable', 'boolean'],
            'selected_by_default' => ['nullable', 'boolean'],
            'invoices_only' => ['nullable', 'boolean', 'prohibited_if:expenses_only,1'],
            'expenses_only' => ['nullable', 'boolean', 'prohibited_if:invoices_only,1'],
        ];
    }
}
