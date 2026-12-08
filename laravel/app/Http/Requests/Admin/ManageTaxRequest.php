<?php

namespace App\Http\Requests\Admin;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageTaxRequest extends FormRequest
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
        $taxId = $this->integer('taxid') ?: null;

        return [
            'taxid' => ['nullable', 'integer', Rule::exists('legacy.taxes', 'id')],
            'name' => [
                'required',
                'string',
                'max:100',
                'not_regex:/\|/',
                Rule::unique('legacy.taxes', 'name')->ignore($taxId),
            ],
            'taxrate' => ['required', 'numeric', 'between:-999999999.99,999999999.99', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.not_regex' => 'The tax name may not contain the | character.',
            'name.unique' => 'A tax with this name already exists.',
            'taxrate.decimal' => 'The tax rate may have no more than 2 decimal places.',
        ];
    }
}
