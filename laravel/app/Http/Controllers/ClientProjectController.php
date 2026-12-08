<?php

namespace App\Http\Controllers;

use App\Application\Sales\InvoicePresentation;
use App\Application\Sales\SalesDocumentPresentation;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Currency;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\LegacyOption;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Ticket;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientProjectController extends Controller
{
    public function index(Request $request, ?int $status = null): View
    {
        $contact = $this->authorizedContact($request);
        abort_if($status !== null && ! in_array($status, [1, 2, 3, 4, 5], true), 404);
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        $projects = $this->visibleProjects($contact)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($status === null, fn (Builder $query) => $query->whereIn('status', [1, 2, 3]))
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderByDesc('project_created')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('client.projects.index', compact('projects', 'status', 'search'));
    }

    public function show(Request $request, Project $project): View
    {
        $contact = $this->authorizeProject($request, $project);
        $project->load('customer:userid,company');
        $permissions = DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->whereIn('permission_id', [1, 2, 3, 4, 5])
            ->pluck('permission_id')->map(fn ($id) => (int) $id)->all();

        return view('client.projects.show', [
            'project' => $project,
            'filesVisible' => $this->featureEnabled($project, 'project_files'),
            'milestonesVisible' => $this->featureEnabled($project, 'project_milestones', 'view_milestones'),
            'tasksVisible' => $this->featureEnabled($project, 'project_tasks', 'view_tasks'),
            'activityVisible' => $this->featureEnabled($project, 'project_activity', 'view_activity_log'),
            'discussionsVisible' => $this->featureEnabled($project, 'project_discussions'),
            'invoicesVisible' => in_array(1, $permissions, true) && $this->featureEnabled($project, 'project_invoices'),
            'estimatesVisible' => in_array(2, $permissions, true) && $this->featureEnabled($project, 'project_estimates'),
            'contractsVisible' => in_array(3, $permissions, true) && $this->featureEnabled($project, 'project_contracts'),
            'proposalsVisible' => in_array(4, $permissions, true) && $this->featureEnabled($project, 'project_proposals'),
            'ticketsVisible' => in_array(5, $permissions, true) && $this->featureEnabled($project, 'project_tickets'),
        ]);
    }

    public function invoices(Request $request, Project $project, InvoicePresentation $invoicePresentation, SalesDocumentPresentation $salesPresentation): View
    {
        return $this->documents($request, $project, 'invoices', 1, 'project_invoices', $invoicePresentation, $salesPresentation);
    }

    public function estimates(Request $request, Project $project, InvoicePresentation $invoicePresentation, SalesDocumentPresentation $salesPresentation): View
    {
        return $this->documents($request, $project, 'estimates', 2, 'project_estimates', $invoicePresentation, $salesPresentation);
    }

    public function contracts(Request $request, Project $project, InvoicePresentation $invoicePresentation, SalesDocumentPresentation $salesPresentation): View
    {
        return $this->documents($request, $project, 'contracts', 3, 'project_contracts', $invoicePresentation, $salesPresentation);
    }

    public function proposals(Request $request, Project $project, InvoicePresentation $invoicePresentation, SalesDocumentPresentation $salesPresentation): View
    {
        return $this->documents($request, $project, 'proposals', 4, 'project_proposals', $invoicePresentation, $salesPresentation);
    }

    public function tickets(Request $request, Project $project): View
    {
        $contact = $this->authorizeProject($request, $project);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', 5)->exists(), 403);
        abort_unless($this->featureEnabled($project, 'project_tickets'), 404);

        $tickets = Ticket::query()->where('userid', $contact->userid)
            ->where('project_id', $project->getKey())->whereNull('merged_ticket_id')
            ->when($this->optionEnabled('only_show_contact_tickets') && ! $contact->is_primary,
                fn (Builder $query) => $query->where('contactid', $contact->getKey()))
            ->with('statusRecord:ticketstatusid,name')
            ->orderByDesc('lastreply')->orderByDesc('date')->orderByDesc('ticketid')
            ->paginate(25);

        return view('client.projects.tickets', compact('project', 'tickets'));
    }

    public function milestones(Request $request, Project $project): View
    {
        $this->authorizeFeature($request, $project, 'project_milestones', 'view_milestones');
        $milestones = DB::connection('legacy')->table('milestones')
            ->where('project_id', $project->getKey())->where('hide_from_customer', 0)
            ->orderBy('milestone_order')->orderBy('id')->paginate(25);

        return view('client.projects.milestones', compact('project', 'milestones'));
    }

    public function tasks(Request $request, Project $project): View
    {
        $this->authorizeFeature($request, $project, 'project_tasks', 'view_tasks');
        $tasks = $this->visibleTasks($project)
            ->select('tasks.id', 'tasks.name', 'tasks.status', 'tasks.startdate', 'tasks.duedate', 'milestone.name as milestone_name')
            ->orderBy('tasks.status')
            ->orderBy('tasks.duedate')->orderBy('tasks.id')
            ->paginate(25);

        return view('client.projects.tasks', compact('project', 'tasks'));
    }

    public function task(Request $request, Project $project, int $task, LegacyHtmlPurifier $purifier): View
    {
        $this->authorizeFeature($request, $project, 'project_tasks', 'view_tasks');
        $record = $this->visibleTasks($project)
            ->where('tasks.id', $task)
            ->select('tasks.*', 'milestone.name as milestone_name')->first();
        abort_unless($record !== null, 404);

        $settings = DB::connection('legacy')->table('project_settings')
            ->where('project_id', $project->getKey())
            ->whereIn('name', ['view_task_checklist_items', 'view_task_comments'])
            ->pluck('value', 'name');
        $checklist = (int) ($settings['view_task_checklist_items'] ?? 0) === 1
            ? DB::connection('legacy')->table('task_checklist_items')->where('taskid', $task)
                ->orderBy('list_order')->orderBy('id')->get()
            : collect();
        $comments = (int) ($settings['view_task_comments'] ?? 0) === 1
            ? DB::connection('legacy')->table('task_comments')->where('taskid', $task)
                ->orderBy('dateadded')->orderBy('id')->paginate(20)
            : null;

        return view('client.projects.task', [
            'project' => $project, 'task' => $record, 'checklist' => $checklist,
            'comments' => $comments, 'safeDescription' => $purifier->purify((string) $record->description),
        ]);
    }

    public function activity(Request $request, Project $project): View
    {
        $this->authorizeFeature($request, $project, 'project_activity', 'view_activity_log');
        $activity = DB::connection('legacy')->table('project_activity')
            ->where('project_id', $project->getKey())->where('visible_to_customer', 1)
            ->orderByDesc('dateadded')->orderByDesc('id')->paginate(25);

        return view('client.projects.activity', compact('project', 'activity'));
    }

    public function discussions(Request $request, Project $project): View
    {
        $this->authorizeFeature($request, $project, 'project_discussions');
        $discussions = DB::connection('legacy')->table('projectdiscussions')
            ->where('project_id', $project->getKey())->where('show_to_customer', 1)
            ->orderByDesc('last_activity')->orderByDesc('datecreated')->orderByDesc('id')
            ->paginate(20);

        return view('client.projects.discussions', compact('project', 'discussions'));
    }

    public function discussion(Request $request, Project $project, int $discussion, LegacyHtmlPurifier $purifier): View
    {
        $this->authorizeFeature($request, $project, 'project_discussions');
        $record = DB::connection('legacy')->table('projectdiscussions')
            ->where('project_id', $project->getKey())->where('id', $discussion)
            ->where('show_to_customer', 1)->first();
        abort_unless($record !== null, 404);
        $comments = DB::connection('legacy')->table('projectdiscussioncomments')
            ->where('discussion_id', $discussion)->where('discussion_type', 'regular')
            ->orderBy('created')->orderBy('id')->paginate(30);
        $safeComments = $comments->getCollection()->mapWithKeys(
            fn (object $comment) => [$comment->id => $purifier->purify((string) $comment->content)],
        );

        return view('client.projects.discussion', [
            'project' => $project, 'discussion' => $record, 'comments' => $comments,
            'safeDescription' => $purifier->purify((string) $record->description),
            'safeComments' => $safeComments,
        ]);
    }

    public function files(Request $request, Project $project, PrivateAttachmentStorage $storage): View
    {
        $this->authorizeFiles($request, $project);
        $files = DB::connection('legacy')->table('project_files')
            ->where('project_id', $project->getKey())->where('visible_to_customer', 1)
            ->orderByDesc('dateadded')->orderByDesc('id')->paginate(25);
        $downloadableIds = $files->getCollection()
            ->filter(fn (object $file) => $storage->path('projects', (int) $project->getKey(), $file) !== null)
            ->pluck('id')->all();

        return view('client.projects.files', compact('project', 'files', 'downloadableIds'));
    }

    public function downloadFile(Request $request, Project $project, int $file, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        $this->authorizeFiles($request, $project);
        $record = DB::connection('legacy')->table('project_files')
            ->where('project_id', $project->getKey())->where('id', $file)
            ->where('visible_to_customer', 1)->first();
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

    private function authorizedContact(Request $request): Contact
    {
        /** @var Contact $contact */
        $contact = $request->user('client');
        abort_unless($contact->active, 403);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', 6)->exists(), 403);

        return $contact;
    }

    private function authorizeProject(Request $request, Project $project): Contact
    {
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleProjects($contact)->whereKey($project->getKey())->exists(), 404);

        return $contact;
    }

    private function documents(Request $request, Project $project, string $kind, int $permissionId, string $feature, InvoicePresentation $invoicePresentation, SalesDocumentPresentation $salesPresentation): View
    {
        $contact = $this->authorizeProject($request, $project);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', $permissionId)->exists(), 403);
        abort_unless($this->featureEnabled($project, $feature), 404);

        $documents = match ($kind) {
            'invoices' => Invoice::query()->where('clientid', $contact->userid)
                ->where('project_id', $project->getKey())
                ->when($this->optionEnabled('exclude_invoice_from_client_area_with_draft_status'),
                    fn (Builder $query) => $query->where('status', '!=', 6))
                ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
                ->orderByDesc('date')->orderByDesc('id')->paginate(25),
            'estimates' => Estimate::query()->where('clientid', $contact->userid)
                ->where('project_id', $project->getKey())
                ->when($this->optionEnabled('exclude_estimate_from_client_area_with_draft_status'),
                    fn (Builder $query) => $query->where('status', '!=', 1))
                ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
                ->orderByDesc('date')->orderByDesc('id')->paginate(25),
            'contracts' => Contract::query()->where('client', $contact->userid)
                ->where('project_id', $project->getKey())->where('not_visible_to_client', 0)
                ->where('trash', 0)->orderByDesc('dateadded')->orderByDesc('id')->paginate(25),
            'proposals' => Proposal::query()->where('project_id', $project->getKey())
                ->where(function (Builder $query) use ($contact): void {
                    $query->where(function (Builder $customer) use ($contact): void {
                        $customer->where('rel_type', 'customer')->where('rel_id', $contact->userid);
                    });
                    $leadId = DB::connection('legacy')->table('clients')
                        ->where('userid', $contact->userid)->value('leadid');
                    if ($leadId !== null && (int) $leadId > 0) {
                        $query->orWhere(function (Builder $lead) use ($leadId): void {
                            $lead->where('rel_type', 'lead')->where('rel_id', $leadId);
                        });
                    }
                })
                ->when($this->optionEnabled('exclude_proposal_from_client_area_with_draft_status'),
                    fn (Builder $query) => $query->where('status', '!=', 6))
                ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
                ->orderByDesc('date')->orderByDesc('id')->paginate(25),
        };

        return view('client.projects.documents', [
            'project' => $project, 'kind' => $kind, 'documents' => $documents,
            'invoicePresentation' => $invoicePresentation, 'salesPresentation' => $salesPresentation,
            'padding' => (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4),
            'removeZeroDecimals' => $this->optionEnabled('remove_decimals_on_zero'),
            'proposalPrefix' => (string) (LegacyOption::query()->where('name', 'proposal_number_prefix')->value('value') ?? 'PRO-'),
            'baseCurrency' => $kind === 'proposals' ? Currency::query()->where('isdefault', 1)->first() : null,
        ]);
    }

    private function optionEnabled(string $name): bool
    {
        return LegacyOption::query()->where('name', $name)->value('value') === '1';
    }

    private function authorizeFiles(Request $request, Project $project): void
    {
        $this->authorizeFeature($request, $project, 'project_files');
    }

    private function authorizeFeature(Request $request, Project $project, string $feature, ?string $setting = null): void
    {
        $this->authorizeProject($request, $project);
        abort_unless($this->featureEnabled($project, $feature, $setting), 404);
    }

    private function visibleProjects(Contact $contact): Builder
    {
        return Project::query()->where('clientid', $contact->userid);
    }

    private function visibleTasks(Project $project): QueryBuilder
    {
        return DB::connection('legacy')->table('tasks as tasks')
            ->leftJoin('milestones as milestone', function ($join) use ($project): void {
                $join->on('milestone.id', '=', 'tasks.milestone')
                    ->where('milestone.project_id', '=', $project->getKey());
            })
            ->where('tasks.rel_type', 'project')->where('tasks.rel_id', $project->getKey())
            ->where('tasks.visible_to_client', 1)
            ->where(function (QueryBuilder $query): void {
                $query->where('tasks.milestone', 0)
                    ->orWhere(function (QueryBuilder $milestone): void {
                        $milestone->whereNotNull('milestone.id')->where('milestone.hide_from_customer', 0);
                    });
            });
    }

    private function featureEnabled(Project $project, string $feature, ?string $setting = null): bool
    {
        $settings = DB::connection('legacy')->table('project_settings')
            ->where('project_id', $project->getKey())
            ->whereIn('name', array_filter(['available_features', $setting]))
            ->pluck('value', 'name');
        if ($setting !== null && (int) ($settings[$setting] ?? 0) !== 1) {
            return false;
        }
        $serialized = $settings['available_features'] ?? null;
        if (! is_string($serialized) || $serialized === '') {
            return false;
        }
        $features = @unserialize($serialized, ['allowed_classes' => false]);

        return is_array($features) && (int) ($features[$feature] ?? 0) === 1;
    }
}
