<?php

namespace App\Http\Controllers\Admin;

use App\Application\Goals\GoalNotificationCandidateReport;
use App\Application\Goals\SaveGoalRecord;
use App\Http\Controllers\Controller;
use App\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class GoalDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize($request);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'integer'],
            'notified' => ['nullable', 'in:0,1'],
        ]);
        $search = trim($data['q'] ?? '');
        $type = $data['type'] ?? null;
        $notified = $data['notified'] ?? '';
        $goals = DB::connection('legacy')->table('goals')
            ->when($search !== '', fn ($query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->when($type !== null, fn ($query) => $query->where('goal_type', $type))
            ->when($notified !== '', fn ($query) => $query->where('notified', $notified))
            ->orderBy('end_date')->orderBy('id')->paginate(25)->withQueryString();
        $types = SaveGoalRecord::TYPES;
        $writesEnabled = $this->writesEnabled();

        return view('admin.goals.index', compact('goals', 'types', 'search', 'type', 'notified', 'writesEnabled'));
    }

    public function create(Request $request): View
    {
        $this->authorizeWrite($request, 'create');

        return $this->form(null);
    }

    public function show(Request $request, int $goal, GoalNotificationCandidateReport $report): View
    {
        $this->authorize($request);
        $record = DB::connection('legacy')->table('goals')->where('id', $goal)->first();
        abort_if($record === null, 404);
        $progress = $report->forGoal($record, $report->legacyToday());
        $member = DB::connection('legacy')->table('staff')->where('staffid', $record->staff_id)->first(['firstname', 'lastname']);
        $contractType = DB::connection('legacy')->table('contracts_types')->where('id', $record->contract_type)->value('name');
        $types = SaveGoalRecord::TYPES;
        $writesEnabled = $this->writesEnabled() && array_key_exists((int) $record->goal_type, $types);

        return view('admin.goals.show', compact('record', 'progress', 'member', 'contractType', 'types', 'writesEnabled'));
    }

    public function edit(Request $request, int $goal): View
    {
        $this->authorizeWrite($request, 'edit');
        $record = DB::connection('legacy')->table('goals')->where('id', $goal)->first();
        abort_if($record === null, 404);
        abort_unless(array_key_exists((int) $record->goal_type, SaveGoalRecord::TYPES), 409);

        return $this->form($record);
    }

    public function store(Request $request, SaveGoalRecord $save): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'create');
        $id = $save->save($staff, $request->all());

        return redirect()->route('staff.goals.show', $id)->with('status', 'Goal added.');
    }

    public function update(Request $request, int $goal, SaveGoalRecord $save): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'edit');
        $save->save($staff, $request->all(), $goal);

        return redirect()->route('staff.goals.show', $goal)->with('status', 'Goal updated.');
    }

    public function destroy(Request $request, int $goal, SaveGoalRecord $save): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'delete');
        $request->validate(['confirm_delete' => ['accepted']]);
        $save->delete($staff, $goal);

        return redirect()->route('staff.goals.index')->with('status', 'Goal deleted.');
    }

    private function form(?object $record): View
    {
        $members = DB::connection('legacy')->table('staff')->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);
        $contractTypes = DB::connection('legacy')->table('contracts_types')->orderBy('name')->get(['id', 'name']);
        $types = SaveGoalRecord::TYPES;

        return view('admin.goals.form', compact('record', 'members', 'contractTypes', 'types'));
    }

    private function authorize(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('view', 'goals'), 403);

        return $staff;
    }

    private function authorizeWrite(Request $request, string $capability): Staff
    {
        $staff = $this->authorize($request);
        abort_unless($staff->canPerform($capability, 'goals'), 403);
        abort_unless($this->writesEnabled(), 503, 'Goal writes are not enabled for this cutover.');

        return $staff;
    }

    private function writesEnabled(): bool
    {
        return config('legacy.goals.record_writes_enabled') && config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }
}
