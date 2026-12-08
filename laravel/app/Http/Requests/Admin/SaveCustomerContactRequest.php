<?php

namespace App\Http\Requests\Admin;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SaveCustomerContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        $customer = $this->route('customer');
        $contact = $this->route('contact');

        if (! $staff instanceof Staff || ! $customer instanceof Customer) {
            return false;
        }

        if ($contact instanceof Contact && (int) $contact->userid !== (int) $customer->getKey()) {
            return false;
        }

        $capability = $contact instanceof Contact ? 'edit' : 'create';

        $assigned = DB::connection('legacy')->table('customer_admins')
            ->where('customer_id', $customer->getKey())->where('staff_id', $staff->getKey())->exists();

        return ($staff->canPerform('view', 'customers') || $assigned)
            && ($staff->canPerform($capability, 'customers') || $assigned);
    }

    public function rules(): array
    {
        $contact = $this->route('contact');

        return [
            'firstname' => ['required', 'string', 'max:300'],
            'lastname' => ['required', 'string', 'max:300'],
            'email' => ['required', 'email', 'max:100', Rule::unique('legacy.contacts', 'email')->ignore($contact?->getKey())],
            'phonenumber' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:200'],
            'direction' => ['nullable', Rule::in(['ltr', 'rtl'])],
            'password' => [$contact instanceof Contact ? 'nullable' : 'required', 'string', 'min:12', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['integer', 'distinct', Rule::in([1, 2, 3, 4, 5, 6])],
            'invoice_emails' => ['sometimes', 'boolean'],
            'estimate_emails' => ['sometimes', 'boolean'],
            'credit_note_emails' => ['sometimes', 'boolean'],
            'contract_emails' => ['sometimes', 'boolean'],
            'task_emails' => ['sometimes', 'boolean'],
            'project_emails' => ['sometimes', 'boolean'],
            'ticket_emails' => ['sometimes', 'boolean'],
        ];
    }
}
