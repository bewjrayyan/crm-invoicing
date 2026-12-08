<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\EstimateRequest;
use App\Models\EstimateRequestStatus;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class EstimateRequestDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'integer', Rule::exists('legacy.estimate_request_status', 'id')],
            'assigned' => ['nullable', 'integer', Rule::exists('legacy.staff', 'staffid')],
        ]);
        $search = trim($filters['q'] ?? '');
        $statusId = $filters['status'] ?? null;
        $assignedId = $staff->canPerform('view', 'estimate_request') ? ($filters['assigned'] ?? null) : null;
        $visible = $this->visibleRequests($staff);
        $requests = (clone $visible)->with(['statusRecord:id,name,color', 'assignee:staffid,firstname,lastname', 'form:id,name'])
            ->when($search !== '', fn (Builder $query) => $query->where('email', 'like', '%'.$search.'%'))
            ->when($statusId, fn (Builder $query) => $query->where('status', $statusId))
            ->when($assignedId, fn (Builder $query) => $query->where('assigned', $assignedId))
            ->orderByDesc('date_added')->orderByDesc('id')->paginate(25)->withQueryString();
        $statuses = EstimateRequestStatus::query()->orderBy('statusorder')->orderBy('id')->get();
        $statusCounts = (clone $visible)->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status');
        $staffMembers = Staff::query()->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);

        return view('admin.estimate-requests.index', compact(
            'requests', 'statuses', 'statusCounts', 'staffMembers', 'search', 'statusId', 'assignedId', 'staff',
        ));
    }

    public function show(Request $request, EstimateRequest $estimateRequest, PrivateAttachmentStorage $storage): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleRequests($staff)->whereKey($estimateRequest->getKey())->exists(), 403);
        $estimateRequest->load(['statusRecord:id,name,color', 'assignee:staffid,firstname,lastname', 'form:id,name']);
        $decoded = json_decode((string) $estimateRequest->submission, true);
        $submission = collect(is_array($decoded) ? $decoded : [])
            ->filter(fn (mixed $entry): bool => is_array($entry) && isset($entry['name']))
            ->map(fn (array $entry): array => [
                'label' => strip_tags((string) ($entry['label'] ?? $entry['name'])),
                'value' => is_array($entry['value'] ?? null)
                    ? implode("\n", array_map('strval', array_filter($entry['value'], 'is_scalar')))
                    : strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", (string) ($entry['value'] ?? ''))),
            ])->values();
        $statuses = EstimateRequestStatus::query()->orderBy('statusorder')->orderBy('id')->get();
        $staffMembers = Staff::query()->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);
        $tags = DB::connection('legacy')->table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'estimate_request')->where('taggables.rel_id', $estimateRequest->getKey())
            ->orderBy('taggables.tag_order')->pluck('tags.name');
        $attachments = DB::connection('legacy')->table('files')->where('rel_type', 'estimate_request')
            ->where('rel_id', $estimateRequest->getKey())->orderByDesc('dateadded')->get();
        $downloadableAttachmentIds = $attachments->filter(fn (object $file): bool => $storage->path('estimate_request', (int) $estimateRequest->getKey(), $file) !== null)->pluck('id')->all();
        $matchingContact = DB::connection('legacy')->table('contacts')->where('email', $estimateRequest->email)
            ->orderBy('id')->first(['id', 'userid', 'firstname', 'lastname']);
        $matchingLead = DB::connection('legacy')->table('leads')->where('email', $estimateRequest->email)
            ->orderBy('id')->first(['id', 'name']);
        $canEdit = $staff->canPerform('edit', 'estimate_request')
            && config('legacy.estimate_requests.staff_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $canDelete = $staff->canPerform('delete', 'estimate_request')
            && config('legacy.estimate_requests.staff_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.estimate-requests.show', compact(
            'estimateRequest', 'submission', 'statuses', 'staffMembers', 'tags', 'attachments',
            'downloadableAttachmentIds', 'matchingContact', 'matchingLead', 'canEdit', 'canDelete', 'staff',
        ));
    }

    public function downloadAttachment(Request $request, EstimateRequest $estimateRequest, int $file, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleRequests($staff)->whereKey($estimateRequest->getKey())->exists(), 403);
        $attachment = DB::connection('legacy')->table('files')->where('id', $file)
            ->where('rel_type', 'estimate_request')->where('rel_id', $estimateRequest->getKey())->first();
        abort_unless($attachment !== null, 404);
        $path = $storage->path('estimate_request', (int) $estimateRequest->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $response = response()->download($path, $attachment->file_name, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function updateStatus(Request $request, EstimateRequest $estimateRequest): RedirectResponse
    {
        $staff = $this->authorizeEdit($request, $estimateRequest);
        $data = $request->validate([
            'status' => ['required', 'integer', Rule::exists('legacy.estimate_request_status', 'id')],
            'integration_gap_acknowledged' => ['accepted'],
        ]);
        DB::connection('legacy')->transaction(function () use ($estimateRequest, $staff, $data): void {
            $locked = EstimateRequest::query()->whereKey($estimateRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->visibleRequests($staff)->whereKey($locked->getKey())->exists(), 403);
            abort_unless(EstimateRequestStatus::query()->whereKey($data['status'])->exists(), 422);
            $locked->status = (int) $data['status'];
            if ($locked->isDirty('status')) {
                $locked->save();
            }
        });

        return to_route('staff.estimate-requests.show', $estimateRequest)->with('status', 'Estimate request status updated. Module hooks were not run.');
    }

    public function updateAssigned(Request $request, EstimateRequest $estimateRequest, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeEdit($request, $estimateRequest);
        $data = $request->validate([
            'assigned' => ['required', 'integer', 'min:0', ...($request->integer('assigned') > 0
                ? [Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)] : [])],
            'integration_gap_acknowledged' => ['accepted'],
        ]);
        DB::connection('legacy')->transaction(function () use ($estimateRequest, $staff, $data, $activity): void {
            $locked = EstimateRequest::query()->whereKey($estimateRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->visibleRequests($staff)->whereKey($locked->getKey())->exists(), 403);
            $oldAssigned = (int) $locked->assigned;
            $newAssigned = (int) $data['assigned'];
            if ($newAssigned !== 0) {
                abort_unless(Staff::query()->whereKey($newAssigned)->where('active', 1)->where('is_not_staff', 0)->exists(), 422);
            }
            $locked->assigned = $newAssigned;
            if ($locked->isDirty('assigned')) {
                $locked->save();
                if ($oldAssigned !== 0 && $newAssigned !== 0) {
                    $assigned = Staff::query()->findOrFail($newAssigned);
                    $activity->record('Estimate Request Assigned to '.trim($assigned->firstname.' '.$assigned->lastname)
                        .' [ID:  '.$locked->getKey().']', $staff);
                }
            }
        });

        $destination = $staff->canPerform('view', 'estimate_request') || (int) $data['assigned'] === (int) $staff->getKey()
            ? to_route('staff.estimate-requests.show', $estimateRequest)
            : to_route('staff.estimate-requests.index');

        return $destination
            ->with('status', 'Assignee updated. Assignment email and realtime notification were not sent.');
    }

    public function updateTags(Request $request, EstimateRequest $estimateRequest): RedirectResponse
    {
        $staff = $this->authorizeEdit($request, $estimateRequest);
        $data = $request->validate(['tags' => ['nullable', 'string', 'max:2200']]);
        $names = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['tags'] ?? '')))));
        if (count($names) > 20 || collect($names)->contains(fn (string $name): bool => mb_strlen($name) > 100
            || strip_tags($name) !== $name)) {
            throw ValidationException::withMessages(['tags' => 'Provide at most 20 plain-text tags of 100 characters each.']);
        }
        DB::connection('legacy')->transaction(function () use ($estimateRequest, $staff, $names): void {
            $locked = EstimateRequest::query()->whereKey($estimateRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->visibleRequests($staff)->whereKey($locked->getKey())->exists(), 403);
            $database = DB::connection('legacy');
            $existing = $database->table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
                ->where('taggables.rel_type', 'estimate_request')->where('taggables.rel_id', $locked->getKey())
                ->orderBy('taggables.tag_order')->pluck('tags.name')->all();
            if ($existing === $names) {
                return;
            }
            $database->table('taggables')->where('rel_type', 'estimate_request')
                ->where('rel_id', $locked->getKey())->delete();
            foreach ($names as $position => $name) {
                $tagId = $database->table('tags')->where('name', $name)->orderBy('id')->value('id');
                if ($tagId === null) {
                    $tagId = $database->table('tags')->insertGetId(['name' => $name]);
                }
                $database->table('taggables')->insert([
                    'rel_id' => $locked->getKey(), 'rel_type' => 'estimate_request',
                    'tag_id' => $tagId, 'tag_order' => $position + 1,
                ]);
            }
        });

        return to_route('staff.estimate-requests.show', $estimateRequest)->with('status', 'Estimate request tags updated.');
    }

    public function destroy(Request $request, EstimateRequest $estimateRequest, PrivateAttachmentStorage $storage, LegacyActivityLogger $activity): RedirectResponse
    {
        abort_unless(config('legacy.estimate_requests.staff_writes_enabled'), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($staff->canPerform('delete', 'estimate_request'), 403);
        abort_unless($this->visibleRequests($staff)->whereKey($estimateRequest->getKey())->exists(), 403);
        $request->validate(['integration_gap_acknowledged' => ['accepted']]);
        $moved = [];
        try {
            DB::connection('legacy')->transaction(function () use ($estimateRequest, $staff, $storage, $activity, &$moved): void {
                $locked = EstimateRequest::query()->whereKey($estimateRequest->getKey())->lockForUpdate()->firstOrFail();
                abort_unless($this->visibleRequests($staff)->whereKey($locked->getKey())->exists(), 403);
                $database = DB::connection('legacy');
                $attachments = $database->table('files')->where('rel_type', 'estimate_request')
                    ->where('rel_id', $locked->getKey())->lockForUpdate()->get();
                $paths = [];
                foreach ($attachments as $attachment) {
                    $path = $storage->path('estimate_request', (int) $locked->getKey(), $attachment);
                    abort_unless($path !== null, 409, 'Import every attachment into Laravel private storage before deleting this request.');
                    $paths[] = $path;
                }
                foreach ($paths as $path) {
                    $moved[$path] = $storage->moveToTrash($path, 'estimate_request', (int) $locked->getKey());
                }
                $database->table('files')->where('rel_type', 'estimate_request')->where('rel_id', $locked->getKey())->delete();
                $database->table('taggables')->where('rel_type', 'estimate_request')->where('rel_id', $locked->getKey())->delete();
                $locked->delete();
                $activity->record('Estimate Request Deleted [Deleted by: '.trim($staff->firstname.' '.$staff->lastname)
                    .', ID: '.$locked->getKey().']', $staff);
            });
        } catch (Throwable $exception) {
            foreach ($moved as $original => $trashed) {
                $storage->restore($trashed, $original);
            }

            throw $exception;
        }

        return to_route('staff.estimate-requests.index')->with('status', 'Estimate request deleted. Attachments remain in private recovery storage.');
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'estimate_request')
            || $staff->canPerform('view_own', 'estimate_request'), 403);
    }

    private function visibleRequests(Staff $staff): Builder
    {
        return EstimateRequest::query()->when(! $staff->canPerform('view', 'estimate_request'),
            fn (Builder $query) => $query->where('assigned', $staff->getKey()));
    }

    private function authorizeEdit(Request $request, EstimateRequest $estimateRequest): Staff
    {
        abort_unless(config('legacy.estimate_requests.staff_writes_enabled'), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($staff->canPerform('edit', 'estimate_request'), 403);
        abort_unless($this->visibleRequests($staff)->whereKey($estimateRequest->getKey())->exists(), 403);

        return $staff;
    }
}
