<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Application\Leads\SaveLeadRecord;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLeadRecordRequest;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LeadRecordController extends Controller
{
    public function create(Request $request, CustomerCustomFields $customFields): View
    {
        $staff = $this->staff($request);

        return $this->form(null, $staff, $customFields);
    }

    public function edit(Request $request, Lead $lead, CustomerCustomFields $customFields): View
    {
        $staff = $this->staff($request);
        $this->authorizeLead($staff, $lead);

        return $this->form($lead, $staff, $customFields);
    }

    public function store(SaveLeadRecordRequest $request, SaveLeadRecord $save, CustomerCustomFields $customFields): RedirectResponse
    {
        $this->assertWritesEnabled();
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->assertCreateSupported($staff);
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'leads');
        $lead = $save->handle($request->validated(), $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'leads'));

        return to_route('staff.leads.show', $lead)->with('status', 'Lead added. Assignment email, realtime notifications and module hooks were not processed.');
    }

    public function update(SaveLeadRecordRequest $request, Lead $lead, SaveLeadRecord $save, CustomerCustomFields $customFields): RedirectResponse
    {
        $this->assertWritesEnabled();
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeLead($staff, $lead);
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'leads');
        $save->handle($request->validated(), $staff, $fields,
            $customFields->validate($request, $fields, fieldTo: 'leads'), $lead);

        return to_route('staff.leads.show', $lead)->with('status', 'Lead updated. Assignment email, realtime notifications and module hooks were not processed.');
    }

    private function form(?Lead $lead, Staff $staff, CustomerCustomFields $customFields): View
    {
        $requiredFields = $lead === null && $this->hasUnavailableRequiredFields($staff);
        $fields = $customFields->fields($staff, editable: true, fieldTo: 'leads');
        $tags = $lead ? DB::connection('legacy')->table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'lead')->where('taggables.rel_id', $lead->getKey())
            ->orderBy('taggables.tag_order')->pluck('tags.name')->implode(', ') : '';

        return view('admin.leads.form', [
            'lead' => $lead,
            'statuses' => LeadStatus::query()->orderBy('statusorder')->orderBy('id')->get(),
            'sources' => LeadSource::query()->orderBy('name')->get(),
            'members' => Staff::query()->where('active', 1)->where('is_not_staff', 0)
                ->orderBy('firstname')->orderBy('lastname')->get(['staffid', 'firstname', 'lastname']),
            'countries' => DB::connection('legacy')->table('countries')->orderBy('short_name')->get(['country_id', 'short_name']),
            'writesEnabled' => $this->writesEnabled() && ($lead !== null || ! $requiredFields),
            'requiredCustomFields' => $requiredFields && $lead === null,
            'customFields' => $customFields,
            'leadCustomFields' => $fields,
            'customFieldValues' => $lead ? $customFields->values((int) $lead->getKey(), $fields, 'leads') : [],
            'tags' => $tags,
        ]);
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_if($staff->is_not_staff, 403);

        return $staff;
    }

    private function authorizeLead(Staff $staff, Lead $lead): void
    {
        abort_unless($staff->canPerform('view', 'leads')
            || (int) $lead->assigned === (int) $staff->getKey()
            || (int) $lead->addedfrom === (int) $staff->getKey()
            || $lead->is_public, 403);
    }

    private function assertCreateSupported(Staff $staff): void
    {
        abort_if($this->hasUnavailableRequiredFields($staff), 503,
            'Lead creation requires administrator-only custom fields.');
    }

    private function hasUnavailableRequiredFields(Staff $staff): bool
    {
        return ! $staff->isAdministrator() && DB::connection('legacy')->table('customfields')
            ->where('fieldto', 'leads')->where('active', 1)->where('required', 1)
            ->where('only_admin', 1)->exists();
    }

    private function assertWritesEnabled(): void
    {
        abort_unless($this->writesEnabled(), 503);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only')
            && (bool) config('legacy.leads.record_writes_enabled');
    }
}
