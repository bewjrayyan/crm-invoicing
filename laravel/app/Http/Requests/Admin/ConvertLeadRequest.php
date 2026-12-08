<?php

namespace App\Http\Requests\Admin;

use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ConvertLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        $lead = $this->route('lead');

        return $staff instanceof Staff && ! $staff->is_not_staff && $lead instanceof Lead
            && $staff->canPerform('create', 'customers')
            && ($staff->canPerform('view', 'leads')
                || (int) $lead->assigned === (int) $staff->getKey()
                || (int) $lead->addedfrom === (int) $staff->getKey()
                || (bool) $lead->is_public);
    }

    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:100'],
            'firstname' => ['required', 'string', 'max:300'],
            'lastname' => ['required', 'string', 'max:300'],
            'email' => ['required', 'email', 'max:100', Rule::unique('legacy.contacts', 'email')],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'phonenumber' => ['nullable', 'string', 'max:30'],
            'title' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url:http,https', 'max:150'],
            'address' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'zip' => ['nullable', 'string', 'max:15'],
            'country' => ['required', 'integer', 'min:0', ...((int) $this->input('country') > 0 ? [Rule::exists('legacy.countries', 'country_id')] : [])],
            'transfer_notes' => ['sometimes', 'boolean'],
            'transfer_consent' => ['sometimes', 'boolean'],
            'field_mapping' => ['sometimes', 'array', 'max:100'],
            'field_mapping.*' => ['required', 'array'],
            'field_mapping.*.mode' => ['required', Rule::in(['customer_custom', 'customer_column', 'contact_column', 'contact_custom', 'skip'])],
            'field_mapping.*.customer_column' => ['nullable', Rule::in(['company', 'vat', 'phonenumber', 'website', 'address', 'city', 'state', 'zip'])],
            'field_mapping.*.contact_column' => ['nullable', Rule::in(['firstname', 'lastname', 'phonenumber', 'title'])],
            'delivery_gap_acknowledged' => ['accepted'],
        ];
    }
}
