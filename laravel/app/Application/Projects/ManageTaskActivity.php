<?php

namespace App\Application\Projects;

use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Staff;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

final class ManageTaskActivity
{
    public function __construct(private readonly LegacyHtmlPurifier $purifier) {}

    public function updateStatus(Task $task, Staff $staff, int $status): void
    {
        DB::connection('legacy')->transaction(function () use ($task, $staff, $status): void {
            $database = DB::connection('legacy');
            $current = $database->table('tasks')->where('id', $task->getKey())->lockForUpdate()->first();
            abort_unless($current !== null, 404);
            if ((int) $current->status === $status) {
                return;
            }

            $completed = $status === 5;
            $database->table('tasks')->where('id', $task->getKey())->update([
                'status' => $status,
                'datefinished' => $completed ? now()->toDateTimeString() : null,
            ]);
            if ($completed) {
                $database->table('taskstimers')->where('task_id', $task->getKey())
                    ->whereNull('end_time')->update(['end_time' => (string) now()->timestamp]);
            }

            if ($current->rel_type === 'project' && $current->rel_id !== null) {
                $key = $completed ? 'project_activity_task_marked_complete'
                    : ((int) $current->status === 5 ? 'project_activity_task_unmarked_complete'
                        : 'not_project_activity_task_status_changed');
                $this->logProjectActivity(
                    (int) $current->rel_id,
                    $staff,
                    $key,
                    (string) $current->name,
                    (int) $current->visible_to_client,
                );
            }
        }, 3);
    }

    public function addComment(Task $task, Staff $staff, string $content): void
    {
        $cleanContent = $this->purifier->purify(trim($content));
        abort_if(trim(strip_tags($cleanContent)) === '', 422, 'The comment cannot be empty after sanitization.');

        DB::connection('legacy')->transaction(function () use ($task, $staff, $cleanContent): void {
            $database = DB::connection('legacy');
            $current = $database->table('tasks')->where('id', $task->getKey())->lockForUpdate()->first();
            abort_unless($current !== null, 404);
            $database->table('task_comments')->insert([
                'taskid' => $task->getKey(),
                'staffid' => $staff->getKey(),
                'contact_id' => 0,
                'file_id' => 0,
                'content' => $cleanContent,
                'dateadded' => now()->toDateTimeString(),
            ]);

            if ($current->rel_type === 'project' && $current->rel_id !== null) {
                $this->logProjectActivity(
                    (int) $current->rel_id,
                    $staff,
                    'project_activity_new_task_comment',
                    (string) $current->name,
                    (int) $current->visible_to_client,
                );
            }
        }, 3);
    }

    public function addChecklistItem(Task $task, Staff $staff, string $description): void
    {
        DB::connection('legacy')->transaction(function () use ($task, $staff, $description): void {
            $database = DB::connection('legacy');
            abort_unless($database->table('tasks')->where('id', $task->getKey())->lockForUpdate()->exists(), 404);
            $order = (int) $database->table('task_checklist_items')->where('taskid', $task->getKey())->max('list_order');
            $database->table('task_checklist_items')->insert([
                'taskid' => $task->getKey(),
                'description' => trim($description),
                'finished' => 0,
                'dateadded' => now()->toDateTimeString(),
                'addedfrom' => $staff->getKey(),
                'finished_from' => 0,
                'list_order' => $order + 1,
            ]);
        }, 3);
    }

    public function toggleChecklistItem(Task $task, Staff $staff, int $itemId): void
    {
        DB::connection('legacy')->transaction(function () use ($task, $staff, $itemId): void {
            $database = DB::connection('legacy');
            $item = $database->table('task_checklist_items')->where('taskid', $task->getKey())
                ->where('id', $itemId)->lockForUpdate()->first();
            abort_unless($item !== null, 404);
            $finished = (int) $item->finished === 0;
            $database->table('task_checklist_items')->where('id', $itemId)->update([
                'finished' => (int) $finished,
                'finished_from' => $finished ? $staff->getKey() : 0,
            ]);
        }, 3);
    }

    private function logProjectActivity(int $projectId, Staff $staff, string $key, string $description, int $visibleToCustomer): void
    {
        DB::connection('legacy')->table('project_activity')->insert([
            'project_id' => $projectId,
            'staff_id' => $staff->getKey(),
            'contact_id' => 0,
            'fullname' => trim($staff->firstname.' '.$staff->lastname),
            'visible_to_customer' => $visibleToCustomer,
            'description_key' => $key,
            'additional_data' => $description,
            'dateadded' => now()->toDateTimeString(),
        ]);
    }
}
