<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProjectRecordController extends Controller
{
    private const SETTINGS = [
        'available_features', 'view_tasks', 'create_tasks', 'edit_tasks', 'comment_on_tasks',
        'view_task_comments', 'view_task_attachments', 'view_task_checklist_items',
        'upload_on_tasks', 'view_task_total_logged_time', 'view_finance_overview',
        'upload_files', 'open_discussions', 'view_milestones', 'view_gantt',
        'view_timesheets', 'view_activity_log', 'view_team_members',
        'hide_tasks_on_main_tasks_table',
    ];

    public function create(Request $request): View
    {
        $staff = $this->authorizeCreate($request);
        $customers = Customer::query()->orderBy('company')->limit(250)->get(['userid', 'company']);
        $staffMembers = Staff::query()->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);

        return view('admin.projects.create', compact('customers', 'staffMembers', 'staff'));
    }

    public function store(Request $request, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeCreate($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:600'],
            'clientid' => ['required', 'integer', Rule::exists('legacy.clients', 'userid')],
            'status' => ['required', 'integer', Rule::in([1, 2, 3, 4, 5])],
            'billing_type' => ['required', 'integer', Rule::in([1, 2, 3])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'deadline' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'description' => ['nullable', 'string', 'max:30000'],
            'project_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'project_rate_per_hour' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'members' => ['nullable', 'array', 'max:30'],
            'members.*' => ['integer', 'distinct', Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)],
        ]);
        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Enter a project name.']);
        }
        $memberIds = array_values(array_unique(array_merge(
            [(int) $staff->getKey()], array_map('intval', $data['members'] ?? []),
        )));
        $id = DB::connection('legacy')->transaction(function () use ($data, $name, $memberIds, $staff, $activity): int {
            abort_unless(Customer::query()->whereKey($data['clientid'])->exists(), 422);
            $activeStaff = Staff::query()->whereIn('staffid', $memberIds)->where('active', 1)
                ->where('is_not_staff', 0)->count();
            abort_unless($activeStaff === count($memberIds), 422);
            $billingType = (int) $data['billing_type'];
            $now = now();
            $id = DB::connection('legacy')->table('projects')->insertGetId([
                'name' => $name,
                'description' => trim(strip_tags((string) ($data['description'] ?? ''))),
                'clientid' => (int) $data['clientid'],
                'status' => (int) $data['status'],
                'billing_type' => $billingType,
                'start_date' => $data['start_date'],
                'deadline' => $data['deadline'] ?? null,
                'project_created' => $now->toDateString(),
                'date_finished' => (int) $data['status'] === 4 ? $now->toDateTimeString() : null,
                'progress' => 0,
                'progress_from_tasks' => 1,
                'project_cost' => $billingType === 1 ? ($data['project_cost'] ?? 0) : 0,
                'project_rate_per_hour' => $billingType === 2 ? ($data['project_rate_per_hour'] ?? 0) : 0,
                'estimated_hours' => $data['estimated_hours'] ?? null,
                'addedfrom' => $staff->getKey(),
                'contact_notification' => 1,
                'notify_contacts' => serialize([]),
            ]);
            DB::connection('legacy')->table('project_members')->insert(array_map(
                fn (int $memberId): array => ['project_id' => $id, 'staff_id' => $memberId], $memberIds,
            ));
            DB::connection('legacy')->table('project_settings')->insert(array_map(
                fn (string $setting): array => [
                    'project_id' => $id, 'name' => $setting,
                    'value' => $setting === 'available_features' ? serialize([]) : '0',
                ], self::SETTINGS,
            ));
            DB::connection('legacy')->table('project_activity')->insert([
                'project_id' => $id, 'staff_id' => $staff->getKey(), 'contact_id' => 0,
                'fullname' => trim($staff->firstname.' '.$staff->lastname),
                'visible_to_customer' => 0, 'description_key' => 'project_activity_created',
                'additional_data' => '', 'dateadded' => $now->toDateTimeString(),
            ]);
            $activity->record('New Project Created [ID: '.$id.']', $staff);

            return $id;
        });

        return to_route('staff.projects.show', $id)
            ->with('status', 'Internal project created on the Laravel clone. Customer access, email and module hooks remain disabled.');
    }

    private function authorizeCreate(Request $request): Staff
    {
        abort_unless(config('legacy.projects.record_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
            503, 'Project creation is not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('create', 'projects'), 403);

        return $staff;
    }
}
