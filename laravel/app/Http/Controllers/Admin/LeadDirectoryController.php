<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\CustomerCustomFields;
use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class LeadDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'integer', 'min:1'],
            'source' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');
        $statusId = $filters['status'] ?? null;
        $sourceId = $filters['source'] ?? null;
        $visible = $this->visibleLeads($staff);
        $leads = (clone $visible)->with(['leadStatus:id,name', 'leadSource:id,name', 'assignee:staffid,firstname,lastname'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('company', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phonenumber', 'like', '%'.$search.'%');
            }))
            ->when($statusId, fn (Builder $query) => $query->where('status', $statusId))
            ->when($sourceId, fn (Builder $query) => $query->where('source', $sourceId))
            ->orderByDesc('dateadded')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $statuses = LeadStatus::query()->orderBy('statusorder')->orderBy('id')->get();
        $sources = LeadSource::query()->orderBy('name')->get();
        $statusCounts = (clone $visible)->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status');

        return view('admin.leads.index', compact('leads', 'statuses', 'sources', 'statusCounts', 'search', 'statusId', 'sourceId'));
    }

    public function show(Request $request, Lead $lead, LegacyClock $clock, PrivateAttachmentStorage $storage, CustomerCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleLeads($staff)->whereKey($lead->getKey())->exists(), 403);
        $lead->load(['leadStatus:id,name', 'leadSource:id,name', 'assignee:staffid,firstname,lastname', 'creator:staffid,firstname,lastname']);
        $leadCustomFields = $customFields->fields($staff, fieldTo: 'leads');
        $leadCustomFieldValues = $customFields->values((int) $lead->getKey(), $leadCustomFields, 'leads');
        $tags = DB::connection('legacy')->table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'lead')->where('taggables.rel_id', $lead->getKey())
            ->orderBy('taggables.tag_order')->pluck('tags.name');
        $notes = DB::connection('legacy')->table('notes')->where('rel_type', 'lead')
            ->where('rel_id', $lead->getKey())->orderByDesc('dateadded')->limit(100)->get();
        $activity = DB::connection('legacy')->table('lead_activity_log')->where('leadid', $lead->getKey())
            ->orderByDesc('date')->limit(100)->get();
        $attachments = DB::connection('legacy')->table('files')->where('rel_type', 'lead')
            ->where('rel_id', $lead->getKey())->orderByDesc('dateadded')->limit(100)->get();
        $downloadableAttachmentIds = $attachments->filter(fn (object $attachment): bool => $storage->path('leads', (int) $lead->getKey(), $attachment) !== null)
            ->pluck('id')->all();
        $reminders = DB::connection('legacy')->table('reminders')->where('rel_type', 'lead')
            ->where('rel_id', $lead->getKey())->orderByDesc('date')->limit(100)->get();
        $reminderStaff = Staff::query()->whereIn('staffid', $reminders->pluck('staff'))
            ->get(['staffid', 'firstname', 'lastname'])->keyBy('staffid');
        $activeStaff = Staff::query()->where('active', 1)->where('is_not_staff', 0)->orderBy('firstname')->orderBy('lastname')
            ->get(['staffid', 'firstname', 'lastname']);
        $notesWritesEnabled = (bool) config('legacy.leads.notes_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $reminderWritesEnabled = (bool) config('legacy.leads.reminder_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $attachmentWritesEnabled = (bool) config('legacy.leads.attachment_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $legacyNow = $clock->now();

        return view('admin.leads.show', compact('lead', 'notes', 'activity', 'attachments', 'downloadableAttachmentIds', 'reminders', 'reminderStaff', 'activeStaff', 'notesWritesEnabled', 'reminderWritesEnabled', 'attachmentWritesEnabled', 'legacyNow', 'leadCustomFields', 'leadCustomFieldValues', 'customFields', 'tags'));
    }

    public function downloadAttachment(Request $request, Lead $lead, int $file, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleLeads($staff)->whereKey($lead->getKey())->exists(), 403);
        $attachment = DB::connection('legacy')->table('files')->where('id', $file)
            ->where('rel_type', 'lead')->where('rel_id', $lead->getKey())->first();
        abort_unless($attachment !== null, 404);
        $path = $storage->path('leads', (int) $lead->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $response = response()->download($path, $attachment->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function storeAttachment(Request $request, Lead $lead, LegacyClock $clock, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $lead);
        $request->validate([
            'file' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = explode(',', strtolower((string) LegacyOption::query()->where('name', 'allowed_files')->value('value')));
        if (! in_array('.'.$extension, array_map('trim', $allowed), true)) {
            throw ValidationException::withMessages(['file' => 'This file type is not enabled in the legacy settings.']);
        }

        $mimeType = substr((string) $file->getMimeType(), 0, 40);
        $stored = $storage->store('leads', (int) $lead->getKey(), $file);
        $staffName = trim($staff->firstname.' '.$staff->lastname);
        $createdAt = $clock->now()->toDateTimeString();
        try {
            DB::connection('legacy')->transaction(function () use ($staff, $staffName, $lead, $mimeType, $stored, $createdAt): void {
                DB::connection('legacy')->table('files')->insert([
                    'rel_id' => $lead->getKey(),
                    'rel_type' => 'lead',
                    'file_name' => $stored['file_name'],
                    'filetype' => $mimeType,
                    'visible_to_customer' => 0,
                    'attachment_key' => md5(random_bytes(32)),
                    'staffid' => $staff->getKey(),
                    'contact_id' => 0,
                    'task_comment_id' => 0,
                    'dateadded' => $createdAt,
                ]);
                DB::connection('legacy')->table('lead_activity_log')->insert([
                    'leadid' => $lead->getKey(),
                    'description' => 'not_lead_activity_added_attachment',
                    'date' => $createdAt,
                    'staffid' => $staff->getKey(),
                    'full_name' => $staffName,
                    'custom_activity' => 0,
                ]);
                $recipients = Staff::query()->whereIn('staffid', array_unique([(int) $lead->addedfrom, (int) $lead->assigned]))
                    ->where('staffid', '!=', $staff->getKey())->where('active', 1)->pluck('staffid');
                foreach ($recipients as $recipientId) {
                    DB::connection('legacy')->table('notifications')->insert([
                        'date' => $createdAt,
                        'description' => 'not_lead_added_attachment',
                        'fromuserid' => $staff->getKey(),
                        'fromclientid' => 0,
                        'from_fullname' => $staffName,
                        'touserid' => $recipientId,
                        'link' => 'leads/index/'.$lead->getKey(),
                        'additional_data' => serialize([$lead->name]),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            $storage->delete($stored['path']);

            throw $exception;
        }

        return redirect(route('staff.leads.show', $lead).'#lead-attachments')->with('status', 'Lead attachment added.');
    }

    public function destroyAttachment(Request $request, Lead $lead, int $file, LegacyClock $clock, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $lead);
        $attachment = DB::connection('legacy')->table('files')->where('id', $file)
            ->where('rel_type', 'lead')->where('rel_id', $lead->getKey())->first();
        abort_unless($attachment !== null && ($staff->isAdministrator() || (int) $attachment->staffid === (int) $staff->getKey()), 404);
        $path = $storage->path('leads', (int) $lead->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($staff, $lead, $file, $path, $storage, $clock, &$trashPath): void {
                $record = DB::connection('legacy')->table('files')->where('id', $file)
                    ->where('rel_type', 'lead')->where('rel_id', $lead->getKey())->lockForUpdate()->first();
                abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
                $trashPath = $storage->moveToTrash($path, 'leads', (int) $lead->getKey());
                DB::connection('legacy')->table('files')->where('id', $file)->delete();
                DB::connection('legacy')->table('activity_log')->insert([
                    'description' => 'Lead Attachment Deleted [ID: '.$lead->getKey().']',
                    'date' => $clock->now()->toDateTimeString(),
                    'staffid' => (string) $staff->getKey(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return redirect(route('staff.leads.show', $lead).'#lead-attachments')->with('status', 'Lead attachment deleted.');
    }

    private function authorizeAttachmentWrite(Request $request, Lead $lead): Staff
    {
        abort_unless(config('legacy.leads.attachment_writes_enabled'), 503, 'Lead attachment writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleLeads($staff)->whereKey($lead->getKey())->exists(), 403);

        return $staff;
    }

    public function storeNote(Request $request, Lead $lead, LegacyClock $clock): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $lead);
        $data = $request->validate([
            'description' => ['required', 'string', 'max:10000'],
            'contacted_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $contacted = ! empty($data['contacted_at'])
            ? $clock->atLocalMinute($data['contacted_at'])
            : null;
        if ($contacted !== null && $contacted->greaterThan($clock->now())) {
            throw ValidationException::withMessages(['contacted_at' => 'The contacted time must not be in the future.']);
        }
        $contactedAt = $contacted?->toDateTimeString();
        $createdAt = $clock->now()->toDateTimeString();

        DB::connection('legacy')->transaction(function () use ($staff, $lead, $data, $contactedAt, $contacted, $createdAt): void {
            DB::connection('legacy')->table('notes')->insert([
                'rel_type' => 'lead',
                'rel_id' => $lead->getKey(),
                'description' => nl2br(trim($data['description'])),
                'date_contacted' => $contactedAt,
                'addedfrom' => $staff->getKey(),
                'dateadded' => $createdAt,
            ]);
            if ($contactedAt !== null) {
                $changed = DB::connection('legacy')->table('leads')->where('id', $lead->getKey())
                    ->where(fn (QueryBuilder $query) => $query->whereNull('lastcontact')->orWhere('lastcontact', '!=', $contactedAt))
                    ->update(['lastcontact' => $contactedAt]);
                if ($changed > 0) {
                    $staffName = trim($staff->firstname.' '.$staff->lastname);
                    DB::connection('legacy')->table('lead_activity_log')->insert([
                        'leadid' => $lead->getKey(),
                        'description' => 'not_lead_activity_contacted',
                        'additional_data' => serialize([$staffName, $contacted->format('d-m-Y H:i')]),
                        'date' => $createdAt,
                        'staffid' => $staff->getKey(),
                        'full_name' => $staffName,
                        'custom_activity' => 0,
                    ]);
                }
            }
        });

        return redirect(route('staff.leads.show', $lead).'#lead-notes')->with('status', 'Lead note added.');
    }

    public function updateNote(Request $request, Lead $lead, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $lead);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);
        abort_unless($this->editableNote($staff, $lead, $note)->exists(), 404);
        DB::connection('legacy')->transaction(function () use ($staff, $lead, $note, $data): void {
            $this->editableNote($staff, $lead, $note)->update(['description' => nl2br(trim($data['description']))]);
        });

        return redirect(route('staff.leads.show', $lead).'#lead-notes')->with('status', 'Lead note updated.');
    }

    public function destroyNote(Request $request, Lead $lead, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $lead);
        abort_unless($this->editableNote($staff, $lead, $note)->exists(), 404);
        DB::connection('legacy')->transaction(function () use ($staff, $lead, $note): void {
            $this->editableNote($staff, $lead, $note)->delete();
        });

        return redirect(route('staff.leads.show', $lead).'#lead-notes')->with('status', 'Lead note deleted.');
    }

    public function storeReminder(Request $request, Lead $lead, LegacyClock $clock): RedirectResponse
    {
        $staff = $this->authorizeReminderWrite($request, $lead);
        $data = $this->validatedReminder($request, $clock);
        $assignee = Staff::query()->findOrFail($data['staff']);
        $reminderDate = $clock->atLocalMinute($data['date']);
        $description = nl2br(trim($data['description']));
        $staffName = trim($staff->firstname.' '.$staff->lastname);

        DB::connection('legacy')->transaction(function () use ($staff, $lead, $assignee, $data, $description, $reminderDate, $staffName, $clock): void {
            DB::connection('legacy')->table('reminders')->insert([
                'rel_id' => $lead->getKey(),
                'rel_type' => 'lead',
                'description' => $description,
                'date' => $reminderDate->toDateTimeString(),
                'isnotified' => 0,
                'staff' => $assignee->getKey(),
                'notify_by_email' => (int) ($data['notify_by_email'] ?? false),
                'creator' => $staff->getKey(),
            ]);
            DB::connection('legacy')->table('lead_activity_log')->insert([
                'leadid' => $lead->getKey(),
                'description' => 'not_activity_new_reminder_created',
                'additional_data' => serialize([
                    trim($assignee->firstname.' '.$assignee->lastname),
                    $reminderDate->format('d-m-Y H:i'),
                ]),
                'date' => $clock->now()->toDateTimeString(),
                'staffid' => $staff->getKey(),
                'full_name' => $staffName,
                'custom_activity' => 0,
            ]);
            DB::connection('legacy')->table('activity_log')->insert([
                'description' => 'New Reminder Added [LeadID: '.$lead->getKey().' Description: '.$description.']',
                'date' => $clock->now()->toDateTimeString(),
                'staffid' => (string) $staff->getKey(),
            ]);
        });

        return redirect(route('staff.leads.show', $lead).'#lead-reminders')->with('status', 'Lead reminder added.');
    }

    public function updateReminder(Request $request, Lead $lead, int $reminder, LegacyClock $clock): RedirectResponse
    {
        $staff = $this->authorizeReminderWrite($request, $lead);
        $data = $this->validatedReminder($request, $clock);
        DB::connection('legacy')->transaction(function () use ($staff, $lead, $reminder, $data, $clock): void {
            $record = $this->editableReminder($staff, $lead, $reminder)->lockForUpdate()->first();
            abort_unless($record !== null && ! $record->isnotified, 404);
            $this->editableReminder($staff, $lead, $reminder)->where('isnotified', 0)->update([
                'description' => nl2br(trim($data['description'])),
                'date' => $clock->atLocalMinute($data['date'])->toDateTimeString(),
                'staff' => $data['staff'],
                'notify_by_email' => (int) ($data['notify_by_email'] ?? false),
            ]);
        });

        return redirect(route('staff.leads.show', $lead).'#lead-reminders')->with('status', 'Lead reminder updated.');
    }

    public function destroyReminder(Request $request, Lead $lead, int $reminder, LegacyClock $clock): RedirectResponse
    {
        $staff = $this->authorizeReminderWrite($request, $lead);
        DB::connection('legacy')->transaction(function () use ($staff, $lead, $reminder, $clock): void {
            $record = $this->editableReminder($staff, $lead, $reminder)->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            $this->editableReminder($staff, $lead, $reminder)->delete();
            DB::connection('legacy')->table('activity_log')->insert([
                'description' => 'Reminder Deleted [LeadID: '.$lead->getKey().' Description: '.$record->description.']',
                'date' => $clock->now()->toDateTimeString(),
                'staffid' => (string) $staff->getKey(),
            ]);
        });

        return redirect(route('staff.leads.show', $lead).'#lead-reminders')->with('status', 'Lead reminder deleted.');
    }

    private function authorizeReminderWrite(Request $request, Lead $lead): Staff
    {
        abort_unless(config('legacy.leads.reminder_writes_enabled'), 503, 'Lead reminder writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleLeads($staff)->whereKey($lead->getKey())->exists(), 403);

        return $staff;
    }

    /** @return array{date: string, staff: int, description: string, notify_by_email?: bool} */
    private function validatedReminder(Request $request, LegacyClock $clock): array
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d\TH:i'],
            'staff' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:10000'],
            'notify_by_email' => ['sometimes', 'boolean'],
        ]);
        if ($clock->atLocalMinute($data['date'])->lessThanOrEqualTo($clock->now())) {
            throw ValidationException::withMessages(['date' => 'The reminder time must be in the future.']);
        }
        if (! Staff::query()->whereKey($data['staff'])->where('active', 1)->where('is_not_staff', 0)->exists()) {
            throw ValidationException::withMessages(['staff' => 'Select an active staff member.']);
        }

        return $data;
    }

    private function editableReminder(Staff $staff, Lead $lead, int $reminder): QueryBuilder
    {
        return DB::connection('legacy')->table('reminders')->where('id', $reminder)
            ->where('rel_type', 'lead')->where('rel_id', $lead->getKey())
            ->when(! $staff->isAdministrator(), fn (QueryBuilder $query) => $query->where('creator', $staff->getKey()));
    }

    private function authorizeNoteWrite(Request $request, Lead $lead): Staff
    {
        abort_unless(config('legacy.leads.notes_writes_enabled'), 503, 'Lead note writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleLeads($staff)->whereKey($lead->getKey())->exists(), 403);

        return $staff;
    }

    private function editableNote(Staff $staff, Lead $lead, int $note): QueryBuilder
    {
        return DB::connection('legacy')->table('notes')->where('id', $note)
            ->where('rel_type', 'lead')->where('rel_id', $lead->getKey())
            ->when(! $staff->isAdministrator(), fn (QueryBuilder $query) => $query->where('addedfrom', $staff->getKey()));
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_if($staff->is_not_staff, 403);
    }

    private function visibleLeads(Staff $staff): Builder
    {
        return Lead::query()->when(! $staff->canPerform('view', 'leads'), fn (Builder $query) => $query
            ->where(function (Builder $query) use ($staff): void {
                $query->where('assigned', $staff->getKey())
                    ->orWhere('addedfrom', $staff->getKey())
                    ->orWhere('is_public', 1);
            }));
    }
}
