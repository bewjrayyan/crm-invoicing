<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageCurrencyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $staff = $this->user('staff');

        return $staff instanceof Staff && $staff->isAdministrator();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'currencyid' => ['nullable', 'integer', Rule::exists('legacy.currencies', 'id')],
            'name' => ['required', 'string', 'max:3'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_separator' => ['required', Rule::in([',', '.'])],
            'thousand_separator' => ['present', Rule::in([',', '.', "'", '', ' '])],
            'placement' => ['required', Rule::in(['before', 'after'])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.max' => 'The ISO code may not be greater than 3 characters.',
            'thousand_separator.present' => 'Choose a thousands separator, including none if appropriate.',
        ];
    }
}
