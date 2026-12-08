<?php

namespace App\Http\Controllers\Admin;

use App\Application\Projects\ManageProjectDiscussion;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProjectDiscussionController extends Controller
{
    public function index(Request $request, Project $project): View
    {
        $this->authorizeProject($request, $project);
        $discussions = DB::connection('legacy')->table('projectdiscussions')
            ->where('project_id', $project->getKey())
            ->orderByDesc('last_activity')->orderByDesc('datecreated')->orderByDesc('id')
            ->paginate(20);
        $writesEnabled = $this->writesEnabled();

        return view('admin.projects.discussions.index', compact('project', 'discussions', 'writesEnabled'));
    }

    public function show(Request $request, Project $project, int $discussion): View
    {
        $this->authorizeProject($request, $project);
        $discussionRecord = DB::connection('legacy')->table('projectdiscussions')
            ->where('project_id', $project->getKey())->where('id', $discussion)->first();
        abort_unless($discussionRecord !== null, 404);
        $comments = DB::connection('legacy')->table('projectdiscussioncomments')
            ->where('discussion_id', $discussion)->where('discussion_type', 'regular')
            ->orderBy('created')->orderBy('id')->paginate(30);
        $canReply = $this->writesEnabled() && (int) $discussionRecord->show_to_customer === 0;

        return view('admin.projects.discussions.show', compact('project', 'discussionRecord', 'comments', 'canReply'));
    }

    public function store(Request $request, Project $project, ManageProjectDiscussion $writer): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, $project);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:500'],
            'description' => ['required', 'string', 'max:10000'],
            'notification_ack' => ['accepted'],
        ]);
        $discussionId = $writer->create($project, $staff, $data['subject'], $data['description']);

        return to_route('staff.projects.discussions.show', [$project, $discussionId])
            ->with('status', 'Internal discussion created. Legacy email and notifications were not sent.');
    }

    public function storeComment(Request $request, Project $project, int $discussion, ManageProjectDiscussion $writer): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, $project);
        $data = $request->validate([
            'content' => ['required', 'string', 'max:10000'],
            'notification_ack' => ['accepted'],
        ]);
        $writer->reply($project, $discussion, $staff, $data['content']);

        return to_route('staff.projects.discussions.show', [$project, $discussion])
            ->with('status', 'Reply added. Legacy email and notifications were not sent.');
    }

    private function authorizeProject(Request $request, Project $project): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform('view', 'projects')
            || DB::connection('legacy')->table('project_members')->where('project_id', $project->getKey())
                ->where('staff_id', $staff->getKey())->exists(), 403);

        return $staff;
    }

    private function authorizeWrite(Request $request, Project $project): Staff
    {
        abort_unless(config('legacy.projects.discussions_writes_enabled'), 503,
            'Project discussion writes are not enabled for this cutover.');

        return $this->authorizeProject($request, $project);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.projects.discussions_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
