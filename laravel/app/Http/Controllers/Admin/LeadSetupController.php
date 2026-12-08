<?php

namespace App\Http\Controllers\Admin;

use App\Application\Leads\DeleteLeadSource;
use App\Application\Leads\DeleteLeadStatus;
use App\Application\Leads\ManageLeadSource;
use App\Application\Leads\ManageLeadStatus;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageLeadSourceRequest;
use App\Http\Requests\Admin\ManageLeadStatusRequest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LeadSetupController extends Controller
{
    public function sources(): View
    {
        $sources = LeadSource::query()->orderBy('name')->get();
        $counts = DB::connection('legacy')->table('leads')->selectRaw('source, COUNT(*) aggregate')
            ->whereIn('source', $sources->modelKeys())->groupBy('source')->pluck('aggregate', 'source');

        return view('admin.lead-setup.sources', $this->viewData(compact('sources', 'counts')));
    }

    public function manageSource(ManageLeadSourceRequest $request, ManageLeadSource $manage): RedirectResponse|JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        [$result, $source] = $manage->handle($request->string('name')->toString(), $staff, $id > 0 ? LeadSource::query()->findOrFail($id) : null);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'id' => $source->getKey()]);
        }

        return to_route('staff.lead-sources.index')->with('status', $result === MutationResult::Created ? 'Lead source added successfully.' : 'Lead source updated successfully.');
    }

    public function destroySource(Request $request, LeadSource $leadSource, DeleteLeadSource $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($leadSource, $staff) === MutationResult::Referenced) {
            return to_route('staff.lead-sources.index')->withErrors(['source' => 'This source is referenced by a lead or email integration and cannot be deleted.']);
        }

        return to_route('staff.lead-sources.index')->with('status', 'Lead source deleted.');
    }

    public function statuses(): View
    {
        $statuses = LeadStatus::query()->orderByRaw('statusorder IS NULL')->orderBy('statusorder')->orderBy('id')->get();
        $counts = DB::connection('legacy')->table('leads')->selectRaw('status, COUNT(*) aggregate')
            ->whereIn('status', $statuses->modelKeys())->groupBy('status')->pluck('aggregate', 'status');

        return view('admin.lead-setup.statuses', $this->viewData(compact('statuses', 'counts')));
    }

    public function manageStatus(ManageLeadStatusRequest $request, ManageLeadStatus $manage): RedirectResponse|JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        [$result, $status] = $manage->handle($request->validated(), $staff, $id > 0 ? LeadStatus::query()->findOrFail($id) : null);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'id' => $status->getKey()]);
        }

        return to_route('staff.lead-statuses.index')->with('status', $result === MutationResult::Created ? 'Lead status added successfully.' : 'Lead status updated successfully.');
    }

    public function destroyStatus(Request $request, LeadStatus $leadStatus, DeleteLeadStatus $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($leadStatus, $staff) === MutationResult::Referenced) {
            return to_route('staff.lead-statuses.index')->withErrors(['status' => 'This status is referenced by a lead or email integration and cannot be deleted.']);
        }

        return to_route('staff.lead-statuses.index')->with('status', 'Lead status deleted.');
    }

    /** @param array<string, mixed> $data */
    private function viewData(array $data): array
    {
        return $data + ['writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only')];
    }
}
