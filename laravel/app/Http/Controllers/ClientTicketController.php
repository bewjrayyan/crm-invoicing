<?php

namespace App\Http\Controllers;

use App\Application\Support\AddClientTicketReply;
use App\Application\Support\CreateClientTicket;
use App\Application\Support\TicketCustomFields;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contact;
use App\Models\Department;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketAttachment;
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

final class ClientTicketController extends Controller
{
    public function create(Request $request, TicketCustomFields $customFields): View
    {
        $contact = $this->authorizedContact($request);
        $writesEnabled = $this->creationEnabled();
        abort_unless($writesEnabled, 503, 'Customer ticket creation is not enabled for this cutover.');
        $fields = $customFields->editable();

        $hasProjectsPermission = DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', 6)->exists();
        $token = (string) Str::uuid();
        $request->session()->put('client_ticket_create_token', $token);

        return view('client.tickets.create', [
            'departments' => Department::query()->where('hidefromclient', 0)->orderBy('name')->get(['departmentid', 'name']),
            'priorities' => TicketPriority::query()->orderBy('priorityid')->get(['priorityid', 'name']),
            'services' => $this->option('services') === '1'
                ? TicketService::query()->orderBy('name')->get(['serviceid', 'name']) : collect(),
            'projects' => $hasProjectsPermission
                ? Project::query()->where('clientid', $contact->userid)->orderBy('name')->get(['id', 'name']) : collect(),
            'token' => $token,
            'attachmentWritesEnabled' => (bool) config('legacy.support.ticket_attachments_enabled'),
            'maximumAttachments' => $this->maximumAttachments(),
            'customFields' => $fields,
            'customFieldOptions' => $fields->mapWithKeys(fn (object $field): array => [$field->id => $customFields->options($field)]),
        ]);
    }

    public function store(Request $request, CreateClientTicket $writer, TicketCustomFields $customFields): RedirectResponse
    {
        abort_unless(config('legacy.support.client_ticket_creation_enabled'), 503, 'Customer ticket creation is not enabled for this cutover.');
        $contact = $this->authorizedContact($request);
        abort_if($request->hasFile('attachments') && ! config('legacy.support.ticket_attachments_enabled'), 503);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:300'],
            'department' => ['required', 'integer', Rule::exists('legacy.departments', 'departmentid')->where('hidefromclient', 0)],
            'priority' => ['required', 'integer', Rule::exists('legacy.tickets_priorities', 'priorityid')],
            'service' => ['nullable', 'integer', Rule::exists('legacy.services', 'serviceid')],
            'project_id' => ['nullable', 'integer', Rule::exists('legacy.projects', 'id')->where('clientid', $contact->userid)],
            'message' => ['required', 'string', 'max:10000'],
            'no_email_ack' => ['accepted'],
            'submission_token' => ['required', 'uuid'],
            'attachments' => ['sometimes', 'array', 'max:'.$this->maximumAttachments()],
            'attachments.*' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $expected = $request->session()->get('client_ticket_create_token');
        abort_unless(is_string($expected) && hash_equals($expected, $data['submission_token']), 419);
        if (trim(strip_tags($data['subject'])) === '') {
            throw ValidationException::withMessages(['subject' => 'The subject must contain readable text.']);
        }
        $this->validateAttachmentExtensions($request);
        $fields = $customFields->editable();
        $data['custom_field_values'] = $customFields->validate($request, $fields);
        $data['custom_field_fingerprint'] = $customFields->fingerprint($fields);

        $ticketId = $writer->create($contact, $data, $request->file('attachments', []));
        $request->session()->forget('client_ticket_create_token');

        return to_route('client.tickets.show', $ticketId)->with('status', 'Ticket saved. Email notifications are not yet active.');
    }

    public function index(Request $request, ?int $status = null): View
    {
        $contact = $this->authorizedContact($request);
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        $tickets = $this->visibleTickets($contact)
            ->whereNull('merged_ticket_id')
            ->with(['statusRecord:ticketstatusid,name', 'departmentRecord:departmentid,name'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($status === null, fn (Builder $query) => $query->whereIn('status', [1, 2, 3, 4]))
            ->when($search !== '', fn (Builder $query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->orderByDesc('lastreply')->orderByDesc('date')->orderByDesc('ticketid')
            ->paginate(25)->withQueryString();

        return view('client.tickets.index', [
            'tickets' => $tickets,
            'statuses' => TicketStatus::query()->orderBy('statusorder')->get(['ticketstatusid', 'name']),
            'currentStatus' => $status,
            'search' => $search,
            'creationEnabled' => $this->creationEnabled(),
        ]);
    }

    public function show(Request $request, Ticket $ticket, LegacyHtmlPurifier $purifier, PrivateAttachmentStorage $storage, TicketCustomFields $customFields): View|RedirectResponse
    {
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleTickets($contact)->whereKey($ticket->getKey())->exists(), 404);
        if ($ticket->merged_ticket_id !== null) {
            $primary = $this->visibleTickets($contact)->whereKey($ticket->merged_ticket_id)->firstOrFail();

            return to_route('client.tickets.show', $primary);
        }

        $ticket->load([
            'statusRecord:ticketstatusid,name', 'priorityRecord:priorityid,name',
            'departmentRecord:departmentid,name',
            'replies' => fn ($query) => $query->orderBy('date')->orderBy('id'),
            'attachments' => fn ($query) => $query->orderBy('id'),
        ]);
        $safeMessages = $ticket->replies->mapWithKeys(
            fn ($reply) => [$reply->id => $purifier->purify((string) $reply->message)],
        );
        $downloadableAttachmentIds = $ticket->attachments
            ->filter(fn (TicketAttachment $attachment) => $storage->path('tickets', (int) $ticket->getKey(), $attachment) !== null)
            ->pluck('id')->all();
        $replyWritesEnabled = config('legacy.support.client_ticket_replies_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $replyToken = null;
        if ($replyWritesEnabled) {
            $replyToken = (string) Str::uuid();
            $request->session()->put('client_ticket_reply_token.'.$ticket->getKey(), $replyToken);
        }

        return view('client.tickets.show', [
            'ticket' => $ticket,
            'safeTicketMessage' => $purifier->purify((string) $ticket->message),
            'safeReplyMessages' => $safeMessages,
            'downloadableAttachmentIds' => $downloadableAttachmentIds,
            'replyWritesEnabled' => $replyWritesEnabled,
            'replyToken' => $replyToken,
            'customFieldValues' => $customFields->valuesFor((int) $ticket->getKey(), $customFields->visible()),
        ]);
    }

    public function storeReply(Request $request, Ticket $ticket, AddClientTicketReply $writer): RedirectResponse
    {
        abort_unless(config('legacy.support.client_ticket_replies_enabled'), 503, 'Customer ticket replies are not enabled for this cutover.');
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleTickets($contact)->whereKey($ticket->getKey())->exists(), 404);
        abort_unless($ticket->merged_ticket_id === null, 409);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
            'no_email_ack' => ['accepted'],
            'submission_token' => ['required', 'uuid'],
        ]);
        $tokenKey = 'client_ticket_reply_token.'.$ticket->getKey();
        $expected = $request->session()->get($tokenKey);
        abort_unless(is_string($expected) && hash_equals($expected, $data['submission_token']), 419);

        $writer->add($ticket, $contact, $data['message']);
        $request->session()->forget($tokenKey);

        return to_route('client.tickets.show', $ticket)->with('status', 'Reply saved. Email notifications are not yet active.');
    }

    public function downloadAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleTickets($contact)->whereKey($ticket->getKey())->exists(), 404);
        abort_unless((int) $attachment->ticketid === (int) $ticket->getKey(), 404);
        $path = $storage->path('tickets', (int) $ticket->getKey(), $attachment);
        abort_unless($path !== null, 404);

        return response()->download($path, $attachment->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizedContact(Request $request): Contact
    {
        /** @var Contact $contact */
        $contact = $request->user('client');
        abort_unless($contact->active, 403);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', 5)->exists(), 403);

        return $contact;
    }

    private function visibleTickets(Contact $contact): Builder
    {
        $query = Ticket::query()->where('userid', $contact->userid);
        $onlyOwn = DB::connection('legacy')->table('options')
            ->where('name', 'only_show_contact_tickets')->value('value') === '1';
        if ($onlyOwn && ! $contact->is_primary) {
            $query->where('contactid', $contact->getKey());
        }

        return $query;
    }

    private function creationEnabled(): bool
    {
        return (bool) config('legacy.support.client_ticket_creation_enabled')
            && (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }

    private function option(string $name): ?string
    {
        return DB::connection('legacy')->table('options')->where('name', $name)->value('value');
    }

    private function maximumAttachments(): int
    {
        return max(0, min(10, (int) $this->option('maximum_allowed_ticket_attachments')));
    }

    private function validateAttachmentExtensions(Request $request): void
    {
        $allowed = array_map('trim', explode(',', strtolower((string) $this->option('ticket_attachments_file_extensions'))));
        foreach ($request->file('attachments', []) as $index => $file) {
            if (! in_array('.'.strtolower($file->getClientOriginalExtension()), $allowed, true)) {
                throw ValidationException::withMessages(['attachments.'.$index => 'This file type is not enabled for ticket attachments.']);
            }
        }
    }
}
