<?php

namespace App\Application\Projects;

use App\Models\Project;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageProjectDiscussion
{
    public function create(Project $project, Staff $staff, string $subject, string $description): int
    {
        $subject = trim(strip_tags($subject));
        $description = trim(strip_tags($description));
        abort_if($subject === '' || $description === '', 422, 'The discussion subject and description must contain text.');

        return DB::connection('legacy')->transaction(function () use ($project, $staff, $subject, $description): int {
            $database = DB::connection('legacy');
            abort_unless($database->table('projects')->where('id', $project->getKey())->lockForUpdate()->exists(), 404);
            $discussionId = $database->table('projectdiscussions')->insertGetId([
                'project_id' => $project->getKey(),
                'subject' => $subject,
                'description' => nl2br($description),
                'show_to_customer' => 0,
                'datecreated' => now()->toDateTimeString(),
                'last_activity' => null,
                'staff_id' => $staff->getKey(),
                'contact_id' => 0,
            ]);
            $this->logActivity($project->getKey(), $staff, 'project_activity_created_discussion', $subject);

            return $discussionId;
        }, 3);
    }

    public function reply(Project $project, int $discussionId, Staff $staff, string $content): int
    {
        $content = trim(strip_tags($content));
        abort_if($content === '', 422, 'The reply must contain text.');

        return DB::connection('legacy')->transaction(function () use ($project, $discussionId, $staff, $content): int {
            $database = DB::connection('legacy');
            $discussion = $database->table('projectdiscussions')
                ->where('project_id', $project->getKey())->where('id', $discussionId)->lockForUpdate()->first();
            abort_unless($discussion !== null, 404);
            abort_if((int) $discussion->show_to_customer === 1, 409, 'Customer-visible discussions require the legacy notification workflow.');
            $now = now()->toDateTimeString();
            $commentId = $database->table('projectdiscussioncomments')->insertGetId([
                'discussion_id' => $discussionId,
                'discussion_type' => 'regular',
                'parent' => null,
                'created' => $now,
                'modified' => null,
                'content' => $content,
                'staff_id' => $staff->getKey(),
                'contact_id' => 0,
                'fullname' => trim($staff->firstname.' '.$staff->lastname),
                'file_name' => null,
                'file_mime_type' => null,
            ]);
            $database->table('projectdiscussions')->where('id', $discussionId)->update(['last_activity' => $now]);
            $this->logActivity($project->getKey(), $staff, 'project_activity_commented_on_discussion', $discussion->subject);

            return $commentId;
        }, 3);
    }

    private function logActivity(int $projectId, Staff $staff, string $key, string $subject): void
    {
        DB::connection('legacy')->table('project_activity')->insert([
            'project_id' => $projectId,
            'staff_id' => $staff->getKey(),
            'contact_id' => 0,
            'fullname' => trim($staff->firstname.' '.$staff->lastname),
            'visible_to_customer' => 0,
            'description_key' => $key,
            'additional_data' => $subject,
            'dateadded' => now()->toDateTimeString(),
        ]);
    }
}
