<?php

namespace App\Http\Controllers\Admin;

use App\Application\Projects\ManageTaskActivity;
use App\Http\Controllers\Controller;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Models\Task;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TaskDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3, 4, 5])],
            'project_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $projectId = isset($validated['project_id']) ? (int) $validated['project_id'] : null;

        $tasks = $this->visibleTasks($staff)
            ->with(['assignees:staffid,firstname,lastname'])
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($projectId !== null, fn (Builder $query) => $query->where('rel_type', 'project')->where('rel_id', $projectId))
            ->orderByDesc('dateadded')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin.tasks.index', compact('tasks', 'search', 'status', 'projectId'));
    }

    public function show(Request $request, Task $task): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleTasks($staff)->whereKey($task->getKey())->exists(), 403);

        $task->load([
            'creator:staffid,firstname,lastname',
            'assignees:staffid,firstname,lastname',
            'followers:staffid,firstname,lastname',
            'checklistItems' => fn ($query) => $query->orderBy('list_order')->orderBy('id'),
            'comments' => fn ($query) => $query->with('author:staffid,firstname,lastname')->orderByDesc('dateadded')->orderByDesc('id'),
        ]);
        $project = $task->rel_type === 'project' ? $task->project()->first() : null;
        $canViewProject = $project && ($staff->canPerform('view', 'projects')
            || DB::connection('legacy')->table('project_members')
                ->where('project_id', $project->getKey())->where('staff_id', $staff->getKey())->exists());
        $taskWritesEnabled = (bool) config('legacy.tasks.activity_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $canChangeStatus = $taskWritesEnabled && $this->canChangeStatus($staff, $task);

        return view('admin.tasks.show', compact('task', 'project', 'canViewProject', 'taskWritesEnabled', 'canChangeStatus'));
    }

    public function updateStatus(Request $request, Task $task, ManageTaskActivity $activity): RedirectResponse
    {
        $this->authorizeTaskWrite($request, $task);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->canChangeStatus($staff, $task), 403);
        $data = $request->validate([
            'status' => ['required', 'integer', Rule::in([1, 2, 3, 4, 5])],
            'notification_ack' => ['accepted'],
        ]);
        $activity->updateStatus($task, $staff, (int) $data['status']);

        return to_route('staff.tasks.show', $task)->with('status', 'Task status updated. Legacy notifications were not sent.');
    }

    public function storeComment(Request $request, Task $task, ManageTaskActivity $activity): RedirectResponse
    {
        $staff = $this->authorizeTaskWrite($request, $task);
        $data = $request->validate([
            'content' => ['required', 'string', 'max:10000'],
            'notification_ack' => ['accepted'],
        ]);
        $activity->addComment($task, $staff, $data['content']);

        return to_route('staff.tasks.show', $task)->with('status', 'Comment added. Legacy notifications were not sent.');
    }

    public function storeChecklistItem(Request $request, Task $task, ManageTaskActivity $activity): RedirectResponse
    {
        $staff = $this->authorizeTaskWrite($request, $task);
        $data = $request->validate(['description' => ['required', 'string', 'max:2000']]);
        $activity->addChecklistItem($task, $staff, $data['description']);

        return to_route('staff.tasks.show', $task)->with('status', 'Checklist item added.');
    }

    public function toggleChecklistItem(Request $request, Task $task, int $item, ManageTaskActivity $activity): RedirectResponse
    {
        $staff = $this->authorizeTaskWrite($request, $task);
        $activity->toggleChecklistItem($task, $staff, $item);

        return to_route('staff.tasks.show', $task)->with('status', 'Checklist item updated.');
    }

    private function authorizeTaskWrite(Request $request, Task $task): Staff
    {
        abort_unless(config('legacy.tasks.activity_writes_enabled'), 503, 'Task activity writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleTasks($staff)->whereKey($task->getKey())->exists(), 403);

        return $staff;
    }

    private function canChangeStatus(Staff $staff, Task $task): bool
    {
        return $staff->canPerform('edit', 'tasks')
            || ((int) $task->addedfrom === (int) $staff->getKey() && ! $task->is_added_from_contact)
            || DB::connection('legacy')->table('task_assigned')->where('taskid', $task->getKey())
                ->where('staffid', $staff->getKey())->exists();
    }

    private function visibleTasks(Staff $staff): Builder
    {
        $query = Task::query();
        if ($staff->canPerform('view', 'tasks')) {
            return $query;
        }

        $staffId = $staff->getKey();
        $showProjectTasks = LegacyOption::query()
            ->where('name', 'show_all_tasks_for_project_member')->value('value') === '1';

        return $query->where(function (Builder $query) use ($staffId, $showProjectTasks): void {
            $query->whereIn('id', DB::connection('legacy')->table('task_assigned')->select('taskid')->where('staffid', $staffId))
                ->orWhereIn('id', DB::connection('legacy')->table('task_followers')->select('taskid')->where('staffid', $staffId))
                ->orWhere(fn (Builder $query) => $query->where('addedfrom', $staffId)->where('is_added_from_contact', false))
                ->orWhere('is_public', true);

            if ($showProjectTasks) {
                $query->orWhere(fn (Builder $query) => $query->where('rel_type', 'project')
                    ->whereIn('rel_id', DB::connection('legacy')->table('project_members')
                        ->select('project_id')->where('staff_id', $staffId)));
            }
        });
    }
}
