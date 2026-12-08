<?php

namespace App\Http\Controllers\Admin;

use App\Application\ReferenceData\MutationResult;
use App\Application\Support\DeletePredefinedReply;
use App\Application\Support\DeleteTicketPriority;
use App\Application\Support\DeleteTicketService;
use App\Application\Support\DeleteTicketStatus;
use App\Application\Support\ManagePredefinedReply;
use App\Application\Support\ManageTicketPriority;
use App\Application\Support\ManageTicketService;
use App\Application\Support\ManageTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManagePredefinedReplyRequest;
use App\Http\Requests\Admin\ManageTicketPriorityRequest;
use App\Http\Requests\Admin\ManageTicketServiceRequest;
use App\Http\Requests\Admin\ManageTicketStatusRequest;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\LegacyOption;
use App\Models\PredefinedReply;
use App\Models\Staff;
use App\Models\TicketPriority;
use App\Models\TicketService;
use App\Models\TicketStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TicketSetupController extends Controller
{
    public function priorities(): View
    {
        $priorities = TicketPriority::query()->orderBy('priorityid')->get();
        $counts = DB::connection('legacy')->table('tickets')->selectRaw('priority, COUNT(*) aggregate')
            ->whereIn('priority', $priorities->modelKeys())->groupBy('priority')->pluck('aggregate', 'priority');

        return view('admin.ticket-setup.priorities', $this->viewData(compact('priorities', 'counts')));
    }

    public function managePriority(ManageTicketPriorityRequest $request, ManageTicketPriority $manage): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        $result = $manage->handle(
            $request->string('name')->toString(),
            $staff,
            $id > 0 ? TicketPriority::query()->findOrFail($id) : null,
        );

        return to_route('staff.ticket-priorities.index')->with('status', $result === MutationResult::Created
            ? 'Ticket priority added successfully.' : 'Ticket priority updated successfully.');
    }

    public function destroyPriority(Request $request, TicketPriority $ticketPriority, DeleteTicketPriority $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($ticketPriority, $staff) === MutationResult::Referenced) {
            return to_route('staff.ticket-priorities.index')->withErrors(['priority' => 'This priority is referenced by a ticket and cannot be deleted.']);
        }

        return to_route('staff.ticket-priorities.index')->with('status', 'Ticket priority deleted.');
    }

    public function statuses(): View
    {
        $statuses = TicketStatus::query()->orderByRaw('statusorder IS NULL')->orderBy('statusorder')->orderBy('ticketstatusid')->get();
        $counts = DB::connection('legacy')->table('tickets')->selectRaw('status, COUNT(*) aggregate')
            ->whereIn('status', $statuses->modelKeys())->groupBy('status')->pluck('aggregate', 'status');

        return view('admin.ticket-setup.statuses', $this->viewData(compact('statuses', 'counts')));
    }

    public function manageStatus(ManageTicketStatusRequest $request, ManageTicketStatus $manage): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        $result = $manage->handle($request->validated(), $staff, $id > 0 ? TicketStatus::query()->findOrFail($id) : null);

        return to_route('staff.ticket-statuses.index')->with('status', $result === MutationResult::Created
            ? 'Ticket status added successfully.' : 'Ticket status updated successfully.');
    }

    public function destroyStatus(Request $request, TicketStatus $ticketStatus, DeleteTicketStatus $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return match ($delete->handle($ticketStatus, $staff)) {
            MutationResult::DefaultProtected => to_route('staff.ticket-statuses.index')->withErrors(['status' => 'Default ticket statuses cannot be deleted.']),
            MutationResult::Referenced => to_route('staff.ticket-statuses.index')->withErrors(['status' => 'This status is referenced by a ticket and cannot be deleted.']),
            default => to_route('staff.ticket-statuses.index')->with('status', 'Ticket status deleted.'),
        };
    }

    public function services(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $services = TicketService::query()->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->paginate(25)->withQueryString();
        $counts = DB::connection('legacy')->table('tickets')->selectRaw('service, COUNT(*) aggregate')
            ->whereIn('service', $services->getCollection()->modelKeys())->groupBy('service')->pluck('aggregate', 'service');

        return view('admin.ticket-setup.services', $this->viewData(compact('services', 'counts', 'search')));
    }

    public function manageService(ManageTicketServiceRequest $request, ManageTicketService $manage): RedirectResponse|JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        [$result, $service] = $manage->handle(
            $request->string('name')->toString(),
            $staff,
            $id > 0 ? TicketService::query()->findOrFail($id) : null,
        );
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'id' => $service->getKey(), 'name' => $service->name]);
        }

        return to_route('staff.ticket-services.index')->with('status', $result === MutationResult::Created
            ? 'Ticket service added successfully.' : 'Ticket service updated successfully.');
    }

    public function destroyService(Request $request, TicketService $ticketService, DeleteTicketService $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($ticketService, $staff) === MutationResult::Referenced) {
            return to_route('staff.ticket-services.index')->withErrors(['service' => 'This service is referenced by a ticket and cannot be deleted.']);
        }

        return to_route('staff.ticket-services.index')->with('status', 'Ticket service deleted.');
    }

    public function predefinedReplies(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $replies = PredefinedReply::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.ticket-setup.predefined-replies', $this->viewData(compact('replies', 'search')));
    }

    public function predefinedReply(
        Request $request,
        LegacyHtmlPurifier $purifier,
        ?PredefinedReply $predefinedReply = null,
    ): View {
        $this->authorizeSavedReplies($request);

        return view('admin.ticket-setup.predefined-reply', [
            'predefinedReply' => $predefinedReply,
            'previewMessage' => $predefinedReply ? $purifier->purify($predefinedReply->message) : null,
        ]);
    }

    public function managePredefinedReply(
        ManagePredefinedReplyRequest $request,
        ManagePredefinedReply $manage,
        ?PredefinedReply $predefinedReply = null,
    ): RedirectResponse|JsonResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        [$result, $reply] = $manage->handle(
            $request->string('name')->toString(),
            $request->string('message')->toString(),
            $staff,
            $predefinedReply,
        );
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'id' => $reply->getKey()]);
        }

        return to_route('staff.predefined-replies.edit', $reply)->with('status', $result === MutationResult::Created
            ? 'Predefined reply added successfully.' : 'Predefined reply updated successfully.');
    }

    public function predefinedReplyJson(PredefinedReply $predefinedReply): JsonResponse
    {
        return response()->json($predefinedReply->only(['id', 'name', 'message']));
    }

    public function destroyPredefinedReply(
        Request $request,
        PredefinedReply $predefinedReply,
        DeletePredefinedReply $delete,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $delete->handle($predefinedReply, $staff);

        return to_route('staff.predefined-replies.index')->with('status', 'Predefined reply deleted.');
    }

    /** @param array<string, mixed> $data */
    private function viewData(array $data): array
    {
        return $data + ['writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only')];
    }

    private function authorizeSavedReplies(Request $request): void
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof Staff && ($staff->isAdministrator() || LegacyOption::query()
            ->where('name', 'staff_members_save_tickets_predefined_replies')
            ->where('value', '1')->exists()), 403);
    }
}
