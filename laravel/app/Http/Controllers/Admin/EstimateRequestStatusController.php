<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\EstimateRequestStatus;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EstimateRequestStatusController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);
        $statuses = EstimateRequestStatus::query()->orderBy('statusorder')->orderBy('id')->get();
        $counts = DB::connection('legacy')->table('estimate_requests')->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status');
        $writesEnabled = config('legacy.estimate_requests.staff_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.estimate-requests.statuses', compact('statuses', 'counts', 'writesEnabled'));
    }

    public function save(Request $request, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.staff_writes_enabled'), 503);
        $data = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('legacy.estimate_request_status', 'id')],
            'name' => ['required', 'string', 'max:50'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'statusorder' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);
        $data['name'] = trim($data['name']);
        if ($data['name'] === '') {
            throw ValidationException::withMessages(['name' => 'Enter a status name.']);
        }
        DB::connection('legacy')->transaction(function () use ($data, $activity, $staff): void {
            $status = isset($data['id']) ? EstimateRequestStatus::query()->whereKey($data['id'])
                ->lockForUpdate()->firstOrFail() : new EstimateRequestStatus;
            $creating = ! $status->exists;
            $status->name = trim($data['name']);
            $status->color = ($data['color'] ?? null) ?: '#757575';
            if (isset($data['statusorder'])) {
                $status->statusorder = (int) $data['statusorder'];
            } elseif ($creating) {
                $status->statusorder = EstimateRequestStatus::query()->count() + 1;
            }
            if ($creating || $status->isDirty()) {
                $status->save();
                $activity->record($creating
                    ? 'New Estimate Request Status Added [StatusID: '.$status->getKey().', Name: '.$status->name.']'
                    : 'Estimate Request Status Updated [StatusID: '.$status->getKey().', Name: '.$status->name.']', $staff);
            }
        });

        return to_route('staff.estimate-requests.statuses.index')->with('status', 'Estimate request status saved.');
    }

    public function destroy(Request $request, EstimateRequestStatus $status, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.staff_writes_enabled'), 503);
        $deleted = DB::connection('legacy')->transaction(function () use ($status, $staff, $activity): bool {
            $status = EstimateRequestStatus::query()->whereKey($status->getKey())->lockForUpdate()->firstOrFail();
            if ($status->flag || DB::connection('legacy')->table('estimate_requests')
                ->where('status', $status->getKey())->exists()
                || DB::connection('legacy')->table('estimate_request_forms')->where('status', $status->getKey())->exists()) {
                return false;
            }
            $status->delete();
            $activity->record('Estimate Request Status Deleted [StatusID: '.$status->getKey().']', $staff);

            return true;
        });

        return to_route('staff.estimate-requests.statuses.index')
            ->with($deleted ? 'status' : 'error', $deleted ? 'Status deleted.' : 'A default or referenced status cannot be deleted.');
    }

    private function authorizeAdmin(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->isAdministrator(), 403);

        return $staff;
    }
}
