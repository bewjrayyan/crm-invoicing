<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SaveCustomerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff) {
            return false;
        }

        $customer = $this->route('customer');
        if (! $customer instanceof Customer) {
            return $staff->canPerform('create', 'customers');
        }

        return $staff->canPerform('edit', 'customers')
            || DB::connection('legacy')->table('customer_admins')
                ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();
    }

    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:100'],
            'vat' => ['nullable', 'string', 'max:50'],
            'phonenumber' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:191'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'zip' => ['nullable', 'string', 'max:15'],
            'groups_in' => ['sometimes', 'array'],
            'groups_in.*' => ['integer', 'distinct', Rule::exists('legacy.customers_groups', 'id')],
        ];
    }
}
