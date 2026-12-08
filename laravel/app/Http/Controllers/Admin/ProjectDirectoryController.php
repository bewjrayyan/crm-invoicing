<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LegacyOption;
use App\Models\Project;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ProjectDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        $projects = $this->visibleProjects($staff)
            ->with('customer:userid,company')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderByDesc('project_created')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $canCreate = $staff->canPerform('create', 'projects')
            && config('legacy.projects.record_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.projects.index', compact('projects', 'search', 'canCreate'));
    }

    public function show(Request $request, Project $project): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleProjects($staff)->whereKey($project->getKey())->exists(), 403);
        $project->load(['customer:userid,company', 'members:staffid,firstname,lastname']);
        $notes = DB::connection('legacy')->table('project_notes')->where('project_id', $project->getKey())
            ->where('staff_id', $staff->getKey())->orderByDesc('dateadded')->orderByDesc('id')
            ->limit(100)->get();
        $notesWritesEnabled = (bool) config('legacy.projects.notes_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.projects.show', compact('project', 'notes', 'notesWritesEnabled'));
    }

    public function files(Request $request, Project $project, PrivateAttachmentStorage $storage): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleProjects($staff)->whereKey($project->getKey())->exists(), 403);
        $files = DB::connection('legacy')->table('project_files')->where('project_id', $project->getKey())
            ->orderByDesc('dateadded')->orderByDesc('id')->paginate(25);
        $downloadableIds = $files->getCollection()->filter(fn (object $file): bool => $storage->path('projects', (int) $project->getKey(), $file) !== null)
            ->pluck('id')->all();
        $fileWritesEnabled = $this->fileWritesEnabled()
            && $this->mayWriteFiles($staff, $project);

        return view('admin.projects.files', compact('project', 'files', 'downloadableIds', 'fileWritesEnabled', 'staff'));
    }

    public function downloadFile(Request $request, Project $project, int $file, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleProjects($staff)->whereKey($project->getKey())->exists(), 403);
        $record = DB::connection('legacy')->table('project_files')
            ->where('project_id', $project->getKey())->where('id', $file)->first();
        abort_unless($record !== null, 404);
        $path = $storage->path('projects', (int) $project->getKey(), $record);
        abort_unless($path !== null, 404);
        $originalName = (string) ($record->original_file_name ?: $record->file_name);
        $downloadName = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', basename(str_replace('\\', '/', $originalName))) ?? '', '.-');
        if ($downloadName === '') {
            $downloadName = 'project-file-'.$file;
        }
        $response = response()->download($path, $downloadName, [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function storeFile(Request $request, Project $project, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeFileWrite($request, $project);
        $request->validate([
            'file' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
            'notification_ack' => ['accepted'],
        ]);
        $file = $request->file('file');
        $allowed = array_map('trim', explode(',', strtolower((string) LegacyOption::query()->where('name', 'allowed_files')->value('value'))));
        if (! in_array('.'.strtolower($file->getClientOriginalExtension()), $allowed, true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not enabled in the legacy settings.']);
        }
        $stored = $storage->store('projects', (int) $project->getKey(), $file);
        try {
            DB::connection('legacy')->transaction(function () use ($project, $staff, $file, $stored): void {
                $now = now()->toDateTimeString();
                DB::connection('legacy')->table('project_files')->insert([
                    'project_id' => $project->getKey(),
                    'file_name' => $stored['file_name'],
                    'original_file_name' => $file->getClientOriginalName(),
                    'subject' => $file->getClientOriginalName(),
                    'filetype' => substr((string) $file->getMimeType(), 0, 50),
                    'dateadded' => $now,
                    'staffid' => $staff->getKey(),
                    'contact_id' => 0,
                    'visible_to_customer' => 0,
                ]);
                $this->logFileActivity($project, $staff, 'project_activity_uploaded_file', $stored['file_name'], $now);
            });
        } catch (Throwable $exception) {
            $storage->delete($stored['path']);

            throw $exception;
        }

        return to_route('staff.projects.files.index', $project)->with('status', 'Project file uploaded privately. Email and notifications were not sent.');
    }

    public function destroyFile(Request $request, Project $project, int $file, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeFileWrite($request, $project);
        $record = DB::connection('legacy')->table('project_files')->where('project_id', $project->getKey())->where('id', $file)->first();
        abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
        abort_if(DB::connection('legacy')->table('projectdiscussioncomments')->where('discussion_type', 'file')
            ->where('discussion_id', $file)->exists(), 409, 'This file has a discussion thread.');
        $path = $storage->path('projects', (int) $project->getKey(), $record);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($project, $staff, $file, $storage, $path, &$trashPath): void {
                $record = DB::connection('legacy')->table('project_files')->where('project_id', $project->getKey())
                    ->where('id', $file)->lockForUpdate()->first();
                abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
                $trashPath = $storage->moveToTrash($path, 'projects', (int) $project->getKey());
                DB::connection('legacy')->table('project_files')->where('id', $file)->delete();
                $this->logFileActivity($project, $staff, 'project_activity_project_file_removed', $record->file_name, now()->toDateTimeString());
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return to_route('staff.projects.files.index', $project)->with('status', 'Project file moved to private recovery storage.');
    }

    public function storeNote(Request $request, Project $project): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $project);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:10000'],
        ]);
        DB::connection('legacy')->table('project_notes')->insert([
            'project_id' => $project->getKey(),
            'staff_id' => $staff->getKey(),
            'title' => $data['title'] ?? null,
            'content' => $data['content'],
            'dateadded' => now()->toDateTimeString(),
        ]);

        return to_route('staff.projects.show', $project)->with('status', 'Project note added.');
    }

    public function updateNote(Request $request, Project $project, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $project);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:10000'],
        ]);
        abort_unless($this->ownNote($project, $staff, $note)->update([
            'title' => $data['title'] ?? null,
            'content' => $data['content'],
        ]) > 0, 404);

        return to_route('staff.projects.show', $project)->with('status', 'Project note updated.');
    }

    public function destroyNote(Request $request, Project $project, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $project);
        abort_unless($this->ownNote($project, $staff, $note)->delete() > 0, 404);

        return to_route('staff.projects.show', $project)->with('status', 'Project note deleted.');
    }

    private function authorizeNoteWrite(Request $request, Project $project): Staff
    {
        abort_unless(config('legacy.projects.notes_writes_enabled'), 503, 'Project note writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleProjects($staff)->whereKey($project->getKey())->exists(), 403);

        return $staff;
    }

    private function authorizeFileWrite(Request $request, Project $project): Staff
    {
        abort_unless(config('legacy.projects.file_writes_enabled'), 503, 'Project file writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($this->visibleProjects($staff)->whereKey($project->getKey())->exists(), 403);
        abort_unless($this->mayWriteFiles($staff, $project), 403);

        return $staff;
    }

    private function mayWriteFiles(Staff $staff, Project $project): bool
    {
        return $staff->canPerform('edit', 'projects') || DB::connection('legacy')->table('project_members')
            ->where('project_id', $project->getKey())->where('staff_id', $staff->getKey())->exists();
    }

    private function fileWritesEnabled(): bool
    {
        return (bool) config('legacy.projects.file_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }

    private function logFileActivity(Project $project, Staff $staff, string $key, string $filename, string $date): void
    {
        DB::connection('legacy')->table('project_activity')->insert([
            'project_id' => $project->getKey(), 'staff_id' => $staff->getKey(), 'contact_id' => 0,
            'fullname' => trim($staff->firstname.' '.$staff->lastname),
            'description_key' => $key, 'additional_data' => $filename,
            'visible_to_customer' => 0, 'dateadded' => $date,
        ]);
    }

    private function ownNote(Project $project, Staff $staff, int $note): \Illuminate\Database\Query\Builder
    {
        return DB::connection('legacy')->table('project_notes')
            ->where('project_id', $project->getKey())->where('staff_id', $staff->getKey())->where('id', $note);
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'projects')
            || DB::connection('legacy')->table('project_members')->where('staff_id', $staff->getKey())->exists(), 403);
    }

    private function visibleProjects(Staff $staff): Builder
    {
        return Project::query()->when(! $staff->canPerform('view', 'projects'), fn (Builder $query) => $query
            ->whereIn('id', DB::connection('legacy')->table('project_members')
                ->select('project_id')->where('staff_id', $staff->getKey())));
    }
}
