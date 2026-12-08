<?php

namespace App\Http\Requests\Admin;

use App\Application\Customers\SaveCustomerAddresses;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveCustomerAddressesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        $customer = $this->route('customer');
        if (! $staff instanceof Staff || ! $customer instanceof Customer) {
            return false;
        }

        $assigned = DB::connection('legacy')->table('customer_admins')
            ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();

        return ($staff->canPerform('view', 'customers') || $assigned)
            && ($staff->canPerform('edit', 'customers') || $assigned);
    }

    public function rules(): array
    {
        $countryIds = DB::connection('legacy')->table('countries')->pluck('country_id')
            ->map(fn ($id) => (int) $id)->push(0)->all();
        $propagationAllowed = (bool) config('legacy.customers.address_propagation_enabled');

        return [
            'billing_street' => ['nullable', 'string', 'max:200'],
            'billing_city' => ['nullable', 'string', 'max:100'],
            'billing_state' => ['nullable', 'string', 'max:100'],
            'billing_zip' => ['nullable', 'string', 'max:100'],
            'billing_country' => ['required', 'integer', Rule::in($countryIds)],
            'shipping_street' => ['nullable', 'string', 'max:200'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_state' => ['nullable', 'string', 'max:100'],
            'shipping_zip' => ['nullable', 'string', 'max:100'],
            'shipping_country' => ['required', 'integer', Rule::in($countryIds)],
            'update_all_other_transactions' => ['sometimes', 'boolean', Rule::prohibitedIf(! $propagationAllowed)],
            'update_credit_notes' => ['sometimes', 'boolean', Rule::prohibitedIf(! $propagationAllowed)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (['billing_street', 'shipping_street'] as $field) {
                $stored = SaveCustomerAddresses::storedStreet($this->input($field));
                if ($stored !== null && mb_strlen($stored) > 200) {
                    $validator->errors()->add($field, 'The formatted street must not exceed 200 characters.');
                }
            }
        }];
    }
}
