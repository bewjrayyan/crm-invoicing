<?php

namespace App\Http\Requests\Admin;

use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveLeadRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff || $staff->is_not_staff) {
            return false;
        }
        $lead = $this->route('lead');
        if (! $lead instanceof Lead || $staff->canPerform('view', 'leads')) {
            return true;
        }

        return (int) $lead->assigned === (int) $staff->getKey()
            || (int) $lead->addedfrom === (int) $staff->getKey()
            || (bool) $lead->is_public;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:300'],
            'title' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:300'],
            'email' => ['nullable', 'email', 'max:150'],
            'phonenumber' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url:http,https', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'address' => ['nullable', 'string', 'max:75'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:50'],
            'zip' => ['nullable', 'string', 'max:15'],
            'country' => ['nullable', 'integer', 'min:0', Rule::exists('legacy.countries', 'country_id')],
            'lead_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'status' => ['required', 'integer', Rule::exists('legacy.leads_status', 'id')],
            'source' => ['required', 'integer', Rule::exists('legacy.leads_sources', 'id')],
            'assigned' => ['nullable', 'integer', 'min:0', Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)],
            'is_public' => ['sometimes', 'boolean'],
            'notification_gap_acknowledged' => ['sometimes', 'accepted'],
            'tags' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
