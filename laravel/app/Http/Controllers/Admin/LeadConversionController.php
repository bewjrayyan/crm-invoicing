<?php

namespace App\Http\Controllers\Admin;

use App\Application\Leads\ConvertLeadToCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConvertLeadRequest;
use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LeadConversionController extends Controller
{
    public function create(Request $request, Lead $lead): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeConversion($staff, $lead);
        $parts = preg_split('/\s+/u', trim($lead->name), 2);
        $leadFields = DB::connection('legacy')->table('customfieldsvalues as values')
            ->leftJoin('customfields as fields', 'fields.id', '=', 'values.fieldid')
            ->where('values.relid', $lead->getKey())->where('values.fieldto', 'leads')
            ->whereNotNull('values.value')->where('values.value', '!=', '')
            ->orderBy('values.id')->get([
                'values.fieldid', 'values.value', 'fields.name', 'fields.fieldto as definition_fieldto',
                'fields.active', 'fields.only_admin',
            ]);
        $hasUnmappableFields = $leadFields->contains(fn (object $field): bool => $field->name === null
            || $field->definition_fieldto !== 'leads' || ! $field->active
            || (! $staff->isAdministrator() && $field->only_admin));
        $alreadyConverted = $lead->date_converted || (int) $lead->client_id > 0
            || DB::connection('legacy')->table('clients')->where('leadid', $lead->getKey())->exists();
        $gdprDeletesLead = DB::connection('legacy')->table('options')
            ->where('name', 'gdpr_after_lead_converted_delete')->value('value') === '1';
        $writesEnabled = (bool) config('legacy.leads.conversion_writes_enabled')
            && (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.leads.convert', [
            'lead' => $lead,
            'firstName' => $parts[0] ?? '',
            'lastName' => $parts[1] ?? '',
            'countries' => DB::connection('legacy')->table('countries')->orderBy('short_name')->get(['country_id', 'short_name']),
            'writesEnabled' => $writesEnabled && ! $alreadyConverted && ! $hasUnmappableFields && ! $gdprDeletesLead,
            'alreadyConverted' => $alreadyConverted,
            'leadFields' => $leadFields,
            'hasUnmappableFields' => $hasUnmappableFields,
            'gdprDeletesLead' => $gdprDeletesLead,
        ]);
    }

    public function store(ConvertLeadRequest $request, Lead $lead, ConvertLeadToCustomer $convert): RedirectResponse
    {
        abort_unless(config('legacy.leads.conversion_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $customer = $convert->handle($lead, $staff, $request->validated());

        return to_route('staff.customers.show', $customer)
            ->with('status', 'Lead converted to customer. Matching unassigned email tickets were transferred. Outbound email and module hooks were not processed.');
    }

    private function authorizeConversion(Staff $staff, Lead $lead): void
    {
        abort_if($staff->is_not_staff, 403);
        abort_unless($staff->canPerform('create', 'customers'), 403);
        abort_unless($staff->canPerform('view', 'leads')
            || (int) $lead->assigned === (int) $staff->getKey()
            || (int) $lead->addedfrom === (int) $staff->getKey()
            || $lead->is_public, 403);
    }
}
