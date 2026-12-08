<?php

namespace App\Http\Controllers\Admin;

use App\Application\Support\AddTicketReply;
use App\Application\Support\CreateTicket;
use App\Application\Support\TicketCustomFields;
use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contact;
use App\Models\Department;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketNote;
use App\Models\TicketPriority;
use App\Models\TicketService;
use App\Models\TicketStatus;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class TicketDirectoryController extends Controller
{
    public function index(Request $request, ?int $status = null, ?int $userid = null): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        $tickets = $this->visibleTickets($staff)
            ->whereNull('merged_ticket_id')
            ->with(['customer:userid,company', 'statusRecord:ticketstatusid,name', 'departmentRecord:departmentid,name'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($userid !== null, fn (Builder $query) => $query->where('userid', $userid))
            ->when($search !== '', fn (Builder $query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->orderByDesc('date')->orderByDesc('ticketid')
            ->paginate(25)->withQueryString();

        $statuses = TicketStatus::query()->orderBy('statusorder')->get(['ticketstatusid', 'name']);
        $canCreateTicket = (bool) config('legacy.support.ticket_creation_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.tickets.index', compact('tickets', 'search', 'statuses', 'status', 'canCreateTicket'));
    }

    public function create(Request $request): View
    {
        abort_unless(config('legacy.support.ticket_creation_enabled'), 503, 'Ticket creation is not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        $departments = Department::query()->orderBy('name');
        if (! $staff->isAdministrator() && $this->option('staff_access_only_assigned_departments') === '1') {
            $departments->whereIn('departmentid', DB::connection('legacy')->table('staff_departments')
                ->select('departmentid')->where('staffid', $staff->getKey()));
        }
        $departments = $departments->get(['departmentid', 'name']);
        $priorities = TicketPriority::query()->orderBy('priorityid')->get(['priorityid', 'name']);
        $services = TicketService::query()->orderBy('name')->get(['serviceid', 'name']);
        $contacts = Contact::query()->where('active', true)->with('customer:userid,company')
            ->orderBy('firstname')->get(['id', 'userid', 'firstname', 'lastname', 'email']);
        $staffMembers = Staff::query()->where('active', true)
            ->when($this->option('access_tickets_to_none_staff_members') !== '1', fn (Builder $query) => $query->where('is_not_staff', false))
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);
        $token = (string) Str::uuid();
        $request->session()->put('ticket_create_token', $token);
        $attachmentWritesEnabled = (bool) config('legacy.support.ticket_attachments_enabled');
        $maximumAttachments = max(0, min(10, (int) $this->option('maximum_allowed_ticket_attachments')));

        return view('admin.tickets.create', compact('departments', 'priorities', 'services', 'contacts', 'staffMembers', 'token', 'attachmentWritesEnabled', 'maximumAttachments'));
    }

    public function store(Request $request, CreateTicket $writer): RedirectResponse
    {
        abort_unless(config('legacy.support.ticket_creation_enabled'), 503, 'Ticket creation is not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_if($request->hasFile('attachments') && ! config('legacy.support.ticket_attachments_enabled'), 503, 'Ticket attachments are not enabled for this cutover.');
        $maximumAttachments = max(0, min(10, (int) $this->option('maximum_allowed_ticket_attachments')));
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer', Rule::exists('legacy.contacts', 'id')->where('active', 1)],
            'name' => ['required_without:contact_id', 'nullable', 'string', 'max:200'],
            'email' => ['required_without:contact_id', 'nullable', 'email', 'max:255'],
            'department' => ['required', 'integer', Rule::exists('legacy.departments', 'departmentid')],
            'priority' => ['required', 'integer', Rule::exists('legacy.tickets_priorities', 'priorityid')],
            'service' => ['nullable', 'integer', Rule::exists('legacy.services', 'serviceid')],
            'assigned' => ['nullable', 'integer', Rule::exists('legacy.staff', 'staffid')->where('active', 1)],
            'subject' => ['required', 'string', 'max:300'],
            'message' => ['required', 'string', 'max:10000'],
            'no_email_ack' => ['accepted'],
            'submission_token' => ['required', 'uuid'],
            'attachments' => ['sometimes', 'array', 'max:'.$maximumAttachments],
            'attachments.*' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $expected = $request->session()->get('ticket_create_token');
        abort_unless(is_string($expected) && hash_equals($expected, $data['submission_token']), 419);
        $this->validateAttachmentExtensions($request);
        $ticketId = $writer->create($data, $staff, $request->file('attachments', []));
        $request->session()->forget('ticket_create_token');

        return to_route('staff.tickets.show', $ticketId)->with('status', 'Ticket created without email.');
    }

    public function show(Request $request, Ticket $ticket, LegacyHtmlPurifier $purifier, PrivateAttachmentStorage $storage, TicketCustomFields $customFields): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        $ticket->load(['customer:userid,company', 'statusRecord:ticketstatusid,name',
            'priorityRecord:priorityid,name', 'departmentRecord:departmentid,name',
            'attachments' => fn ($query) => $query->orderBy('id'),
            'replies' => fn ($query) => $query->orderBy('date', $this->option('ticket_replies_order') === 'desc' ? 'desc' : 'asc')->orderBy('id'),
            'notes' => fn ($query) => $query->with('author:staffid,firstname,lastname')->orderByDesc('dateadded')->orderByDesc('id'),
        ]);

        $downloadableAttachmentIds = $ticket->attachments
            ->filter(fn (TicketAttachment $attachment) => $storage->path('tickets', (int) $ticket->getKey(), $attachment) !== null)
            ->pluck('id')->all();
        $safeTicketMessage = $purifier->purify((string) $ticket->message);
        $safeReplyMessages = $ticket->replies->mapWithKeys(
            fn ($reply) => [$reply->id => $purifier->purify((string) $reply->message)],
        );
        $safeNotes = $ticket->notes->mapWithKeys(
            fn (TicketNote $note) => [$note->id => $purifier->purify((string) $note->description)],
        );
        $statuses = TicketStatus::query()->orderBy('statusorder')->get(['ticketstatusid', 'name']);
        $writesEnabled = (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $replyWritesEnabled = $writesEnabled && (bool) config('legacy.support.ticket_replies_enabled')
            && $ticket->merged_ticket_id === null;
        $attachmentWritesEnabled = $replyWritesEnabled && (bool) config('legacy.support.ticket_attachments_enabled');
        $attachmentDeleteEnabled = $writesEnabled && (bool) config('legacy.support.ticket_attachments_enabled')
            && ($staff->isAdministrator() || $this->option('allow_non_admin_staff_to_delete_ticket_attachments') === '1');
        $maximumAttachments = max(0, min(10, (int) $this->option('maximum_allowed_ticket_attachments')));
        $replyToken = null;
        if ($replyWritesEnabled) {
            $replyToken = (string) Str::uuid();
            $request->session()->put('ticket_reply_token.'.$ticket->getKey(), $replyToken);
        }

        $customFieldValues = $customFields->valuesFor((int) $ticket->getKey(),
            $customFields->visible(staff: true, administrator: $staff->isAdministrator()));
        $customFieldWritesEnabled = $writesEnabled && (bool) config('legacy.support.staff_ticket_custom_fields_enabled')
            && $ticket->merged_ticket_id === null;
        $editableCustomFields = $customFieldWritesEnabled
            ? $customFields->editableForStaff($staff->isAdministrator()) : collect();
        $rawCustomFieldValues = $customFieldWritesEnabled
            ? $customFields->rawValuesFor((int) $ticket->getKey(), $editableCustomFields) : [];

        return view('admin.tickets.show', compact('ticket', 'downloadableAttachmentIds', 'safeTicketMessage', 'safeReplyMessages', 'safeNotes', 'statuses', 'writesEnabled', 'replyWritesEnabled', 'attachmentWritesEnabled', 'attachmentDeleteEnabled', 'maximumAttachments', 'replyToken', 'staff', 'customFieldValues', 'customFieldWritesEnabled', 'editableCustomFields', 'rawCustomFieldValues', 'customFields'));
    }

    public function storeReply(Request $request, Ticket $ticket, AddTicketReply $writer, PrivateAttachmentStorage $storage): RedirectResponse
    {
        abort_unless(config('legacy.support.ticket_replies_enabled'), 503, 'Ticket replies are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        abort_if($request->hasFile('attachments') && ! config('legacy.support.ticket_attachments_enabled'), 503, 'Ticket attachments are not enabled for this cutover.');
        $maximumAttachments = max(0, min(10, (int) $this->option('maximum_allowed_ticket_attachments')));
        $data = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
            'status' => ['required', 'integer', Rule::exists('legacy.tickets_status', 'ticketstatusid')],
            'no_email_ack' => ['accepted'],
            'return_to_list' => ['nullable', 'boolean'],
            'submission_token' => ['required', 'uuid'],
            'attachments' => ['sometimes', 'array', 'max:'.$maximumAttachments],
            'attachments.*' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $tokenKey = 'ticket_reply_token.'.$ticket->getKey();
        $expected = $request->session()->get($tokenKey);
        abort_unless(is_string($expected) && hash_equals($expected, $data['submission_token']), 419);

        $this->validateAttachmentExtensions($request);
        $stored = [];
        try {
            foreach ($request->file('attachments', []) as $file) {
                $attachment = $storage->store('tickets', (int) $ticket->getKey(), $file);
                $stored[] = $attachment + ['filetype' => substr((string) $file->getMimeType(), 0, 40)];
            }
            $writer->add($ticket, $staff, $data['message'], (int) $data['status'], $stored);
        } catch (Throwable $exception) {
            foreach ($stored as $attachment) {
                $storage->delete($attachment['path']);
            }

            throw $exception;
        }
        $request->session()->forget($tokenKey);

        return $request->boolean('return_to_list')
            ? to_route('staff.tickets.index')->with('status', 'Reply saved without email.')
            : to_route('staff.tickets.show', $ticket)->with('status', 'Reply saved without email.');
    }

    public function storeNote(Request $request, Ticket $ticket): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);

        DB::connection('legacy')->transaction(function () use ($ticket, $staff, $data): void {
            $note = new TicketNote;
            $note->forceFill([
                'rel_id' => $ticket->getKey(),
                'rel_type' => 'ticket',
                'description' => nl2br(trim($data['description'])),
                'addedfrom' => $staff->getKey(),
                'dateadded' => now(),
            ]);
            $note->save();
        });

        return to_route('staff.tickets.show', $ticket)->with('status', 'Note added.');
    }

    public function updateNote(Request $request, Ticket $ticket, TicketNote $note): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeNoteMutation($staff, $ticket, $note);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);

        DB::connection('legacy')->transaction(function () use ($note, $data): void {
            $note->description = nl2br(trim($data['description']));
            if ($note->isDirty('description')) {
                $note->save();
            }
        });

        return to_route('staff.tickets.show', $ticket)->with('status', 'Note updated.');
    }

    public function destroyNote(Request $request, Ticket $ticket, TicketNote $note): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeNoteMutation($staff, $ticket, $note);
        DB::connection('legacy')->transaction(fn () => $note->delete());

        return to_route('staff.tickets.show', $ticket)->with('status', 'Note deleted.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        $data = $request->validate([
            'status' => ['required', 'integer', Rule::exists('legacy.tickets_status', 'ticketstatusid')],
        ]);

        DB::connection('legacy')->transaction(function () use ($ticket, $data): void {
            $ticket->status = (int) $data['status'];
            if ($ticket->isDirty('status')) {
                $ticket->save();
            }
        });

        return to_route('staff.tickets.show', $ticket)->with('status', 'Ticket status updated.');
    }

    public function updateCustomFields(Request $request, Ticket $ticket, TicketCustomFields $customFields): RedirectResponse
    {
        abort_unless(config('legacy.support.staff_ticket_custom_fields_enabled'), 503);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        abort_if($ticket->merged_ticket_id !== null, 409);
        $fields = $customFields->editableForStaff($staff->isAdministrator());
        $values = $customFields->validate($request, $fields);
        $fingerprint = $customFields->fingerprint($fields);

        DB::connection('legacy')->transaction(function () use ($ticket, $staff, $customFields, $values, $fingerprint): void {
            $locked = Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();
            abort_if($locked->merged_ticket_id !== null, 409);
            abort_unless($this->visibleTickets($staff)->whereKey($locked->getKey())->exists(), 403);
            $fields = $customFields->editableForStaff($staff->isAdministrator(), lock: true);
            if (! hash_equals($fingerprint, $customFields->fingerprint($fields))) {
                throw ValidationException::withMessages(['custom_fields' => 'Ticket custom fields changed. Reload and try again.']);
            }
            if ($customFields->replaceForStaff((int) $locked->getKey(), $fields, $values)) {
                DB::connection('legacy')->table('activity_log')->insert([
                    'description' => 'Ticket Updated [ID: '.$locked->getKey().']',
                    'staffid' => (string) $staff->getKey(), 'date' => now()->toDateTimeString(),
                ]);
            }
        });

        return to_route('staff.tickets.show', $ticket)->with('status', 'Ticket custom fields updated.');
    }

    public function download(Request $request, TicketAttachment $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($attachment->ticketid)->exists(), 403);

        $path = $storage->path('tickets', (int) $attachment->ticketid, $attachment);
        abort_if($path === null, 404);

        return response()->download($path, $attachment->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment, PrivateAttachmentStorage $storage): RedirectResponse
    {
        abort_unless(config('legacy.support.ticket_attachments_enabled'), 503, 'Ticket attachments are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        abort_unless((int) $attachment->ticketid === (int) $ticket->getKey(), 404);
        abort_unless($staff->isAdministrator() || $this->option('allow_non_admin_staff_to_delete_ticket_attachments') === '1', 403);
        $path = $storage->path('tickets', (int) $ticket->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($ticket, $attachment, $storage, $path, &$trashPath): void {
                $record = DB::connection('legacy')->table('ticket_attachments')->where('id', $attachment->getKey())
                    ->where('ticketid', $ticket->getKey())->lockForUpdate()->first();
                abort_unless($record !== null, 404);
                $trashPath = $storage->moveToTrash($path, 'tickets', (int) $ticket->getKey());
                DB::connection('legacy')->table('ticket_attachments')->where('id', $attachment->getKey())->delete();
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return to_route('staff.tickets.show', $ticket)->with('status', 'Ticket attachment deleted.');
    }

    private function authorizeAccess(Staff $staff): void
    {
        if (! $staff->isAdministrator()
            && $staff->is_not_staff
            && $this->option('access_tickets_to_none_staff_members') !== '1') {
            abort(403);
        }
    }

    private function visibleTickets(Staff $staff): Builder
    {
        return Ticket::query()
            ->when(! $staff->isAdministrator() && $this->option('staff_access_only_assigned_departments') === '1',
                fn (Builder $query) => $query->whereIn('department', DB::connection('legacy')
                    ->table('staff_departments')->select('departmentid')->where('staffid', $staff->getKey())));
    }

    private function option(string $name): ?string
    {
        return LegacyOption::query()->where('name', $name)->value('value');
    }

    private function validateAttachmentExtensions(Request $request): void
    {
        $allowedExtensions = array_map('trim', explode(',', strtolower((string) $this->option('ticket_attachments_file_extensions'))));
        foreach ($request->file('attachments', []) as $index => $file) {
            if (! in_array('.'.strtolower($file->getClientOriginalExtension()), $allowedExtensions, true)) {
                throw ValidationException::withMessages(['attachments.'.$index => 'This file type is not enabled for ticket attachments.']);
            }
        }
    }

    private function authorizeNoteMutation(Staff $staff, Ticket $ticket, TicketNote $note): void
    {
        $this->authorizeAccess($staff);
        abort_unless($this->visibleTickets($staff)->whereKey($ticket->getKey())->exists(), 403);
        abort_unless($note->rel_type === 'ticket' && (int) $note->rel_id === (int) $ticket->getKey(), 404);
        abort_unless($staff->isAdministrator() || (int) $note->addedfrom === (int) $staff->getKey(), 403);
    }
}
