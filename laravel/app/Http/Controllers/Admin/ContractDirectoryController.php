<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyClock;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contract;
use App\Models\ContractType;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ContractDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,expired,trash,signed,unsigned'],
            'type' => ['nullable', 'integer', 'min:1'],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $typeId = $filters['type'] ?? null;
        $clientId = $filters['client_id'] ?? null;
        $today = now()->toDateString();
        $visible = $this->visibleContracts($staff);
        $contracts = (clone $visible)->with(['customer:userid,company', 'contractType:id,name', 'project:id,name'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('subject', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('company', 'like', '%'.$search.'%'));
            }))
            ->when($typeId, fn (Builder $query) => $query->where('contract_type', $typeId))
            ->when($clientId, fn (Builder $query) => $query->where('client', $clientId));
        $contracts = match ($status) {
            'active' => $contracts->where('trash', 0)->where(fn (Builder $query) => $query->whereNull('dateend')->orWhere('dateend', '>', $today)),
            'expired' => $contracts->where('trash', 0)->where('dateend', '<', $today),
            'trash' => $contracts->where('trash', 1),
            'signed' => $contracts->where(fn (Builder $query) => $query->where('signed', 1)->orWhere('marked_as_signed', 1)->orWhere(fn (Builder $query) => $query->whereNotNull('signature')->where('signature', '!=', ''))),
            'unsigned' => $contracts->where('signed', 0)->where('marked_as_signed', 0)->where(fn (Builder $query) => $query->whereNull('signature')->orWhere('signature', '')),
            default => $contracts,
        };
        $contracts = $contracts->orderByDesc('dateadded')->orderByDesc('id')->paginate(25)->withQueryString();
        $types = ContractType::query()->orderBy('name')->get(['id', 'name']);
        $counts = [
            'active' => (clone $visible)->where('trash', 0)->where(fn (Builder $query) => $query->whereNull('dateend')->orWhere('dateend', '>', $today))->count(),
            'expired' => (clone $visible)->where('trash', 0)->where('dateend', '<', $today)->count(),
            'trash' => (clone $visible)->where('trash', 1)->count(),
        ];

        return view('admin.contracts.index', compact('contracts', 'types', 'counts', 'search', 'status', 'typeId', 'clientId'));
    }

    public function show(Request $request, Contract $contract, LegacyHtmlPurifier $purifier, PrivateAttachmentStorage $storage): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleContracts($staff)->whereKey($contract->getKey())->exists(), 403);
        $contract->load(['customer:userid,company', 'contractType:id,name', 'project:id,name', 'creator:staffid,firstname,lastname']);
        $notes = DB::connection('legacy')->table('notes')->where('rel_type', 'contract')
            ->where('rel_id', $contract->getKey())->orderByDesc('dateadded')->limit(100)->get();
        $comments = DB::connection('legacy')->table('contract_comments')->where('contract_id', $contract->getKey())
            ->orderByDesc('dateadded')->limit(100)->get();
        $renewals = DB::connection('legacy')->table('contract_renewals')->where('contractid', $contract->getKey())
            ->orderByDesc('date_renewed')->limit(100)->get();
        $attachments = DB::connection('legacy')->table('files')->where('rel_type', 'contract')
            ->where('rel_id', $contract->getKey())->orderByDesc('dateadded')->limit(100)->get();
        $downloadableAttachmentIds = $attachments->filter(fn (object $attachment): bool => $storage->path('contracts', (int) $contract->getKey(), $attachment) !== null)
            ->pluck('id')->all();
        $safeContent = $purifier->purify((string) $contract->content);
        $notesWritesEnabled = (bool) config('legacy.contracts.notes_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
        $attachmentWritesEnabled = (bool) config('legacy.contracts.attachment_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only')
            && ($staff->canPerform('edit', 'contracts') || ($staff->canPerform('edit_own', 'contracts') && (int) $contract->addedfrom === (int) $staff->getKey()));

        return view('admin.contracts.show', compact('contract', 'notes', 'comments', 'renewals', 'attachments', 'downloadableAttachmentIds', 'safeContent', 'notesWritesEnabled', 'attachmentWritesEnabled'));
    }

    public function storeNote(Request $request, Contract $contract, LegacyClock $clock): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $contract);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);

        $createdAt = $clock->now()->toDateTimeString();
        DB::connection('legacy')->transaction(function () use ($staff, $contract, $data, $createdAt): void {
            DB::connection('legacy')->table('notes')->insert([
                'rel_type' => 'contract',
                'rel_id' => $contract->getKey(),
                'description' => nl2br(trim($data['description'])),
                'addedfrom' => $staff->getKey(),
                'dateadded' => $createdAt,
            ]);
        });

        return redirect(route('staff.contracts.show', $contract).'#contract-notes')->with('status', 'Contract note added.');
    }

    public function updateNote(Request $request, Contract $contract, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $contract);
        $data = $request->validate(['description' => ['required', 'string', 'max:10000']]);
        $record = $this->editableNote($staff, $contract, $note)->first();
        abort_unless($record !== null, 404);

        DB::connection('legacy')->transaction(function () use ($staff, $contract, $note, $data): void {
            $this->editableNote($staff, $contract, $note)
                ->update(['description' => nl2br(trim($data['description']))]);
        });

        return redirect(route('staff.contracts.show', $contract).'#contract-notes')->with('status', 'Contract note updated.');
    }

    public function destroyNote(Request $request, Contract $contract, int $note): RedirectResponse
    {
        $staff = $this->authorizeNoteWrite($request, $contract);
        $record = $this->editableNote($staff, $contract, $note)->first();
        abort_unless($record !== null, 404);

        DB::connection('legacy')->transaction(function () use ($staff, $contract, $note): void {
            $this->editableNote($staff, $contract, $note)->delete();
        });

        return redirect(route('staff.contracts.show', $contract).'#contract-notes')->with('status', 'Contract note deleted.');
    }

    private function authorizeNoteWrite(Request $request, Contract $contract): Staff
    {
        abort_unless(config('legacy.contracts.notes_writes_enabled'), 503, 'Contract note writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleContracts($staff)->whereKey($contract->getKey())->exists(), 403);

        return $staff;
    }

    private function editableNote(Staff $staff, Contract $contract, int $note): QueryBuilder
    {
        return DB::connection('legacy')->table('notes')->where('id', $note)
            ->where('rel_type', 'contract')->where('rel_id', $contract->getKey())
            ->when(! $staff->isAdministrator(), fn (QueryBuilder $query) => $query->where('addedfrom', $staff->getKey()));
    }

    public function downloadAttachment(Request $request, Contract $contract, int $file, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleContracts($staff)->whereKey($contract->getKey())->exists(), 403);
        $attachment = DB::connection('legacy')->table('files')->where('id', $file)
            ->where('rel_type', 'contract')->where('rel_id', $contract->getKey())->first();
        abort_unless($attachment !== null, 404);
        $path = $storage->path('contracts', (int) $contract->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $response = response()->download($path, $attachment->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function storeAttachment(Request $request, Contract $contract, LegacyClock $clock, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $contract);
        $request->validate([
            'file' => ['required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt',
                'extensions:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,zip,rar,mp4,txt'],
        ]);
        $file = $request->file('file');
        $stored = $storage->store('contracts', (int) $contract->getKey(), $file);
        try {
            DB::connection('legacy')->transaction(function () use ($contract, $staff, $clock, $file, $stored): void {
                DB::connection('legacy')->table('files')->insert([
                    'rel_id' => $contract->getKey(),
                    'rel_type' => 'contract',
                    'file_name' => $stored['file_name'],
                    'filetype' => substr((string) $file->getMimeType(), 0, 40),
                    'visible_to_customer' => 0,
                    'attachment_key' => md5(random_bytes(32)),
                    'staffid' => $staff->getKey(),
                    'contact_id' => 0,
                    'task_comment_id' => 0,
                    'dateadded' => $clock->now()->toDateTimeString(),
                ]);
            });
        } catch (Throwable $exception) {
            $storage->delete($stored['path']);

            throw $exception;
        }

        return redirect(route('staff.contracts.show', $contract).'#contract-attachments')->with('status', 'Contract attachment added.');
    }

    public function destroyAttachment(Request $request, Contract $contract, int $file, PrivateAttachmentStorage $storage): RedirectResponse
    {
        $staff = $this->authorizeAttachmentWrite($request, $contract);
        $attachment = DB::connection('legacy')->table('files')->where('id', $file)
            ->where('rel_type', 'contract')->where('rel_id', $contract->getKey())->first();
        abort_unless($attachment !== null && ($staff->isAdministrator() || (int) $attachment->staffid === (int) $staff->getKey()), 404);
        $path = $storage->path('contracts', (int) $contract->getKey(), $attachment);
        abort_unless($path !== null, 404);
        $trashPath = null;
        try {
            DB::connection('legacy')->transaction(function () use ($staff, $contract, $file, $storage, $path, &$trashPath): void {
                $record = DB::connection('legacy')->table('files')->where('id', $file)
                    ->where('rel_type', 'contract')->where('rel_id', $contract->getKey())->lockForUpdate()->first();
                abort_unless($record !== null && ($staff->isAdministrator() || (int) $record->staffid === (int) $staff->getKey()), 404);
                $trashPath = $storage->moveToTrash($path, 'contracts', (int) $contract->getKey());
                DB::connection('legacy')->table('files')->where('id', $file)->delete();
            });
        } catch (Throwable $exception) {
            if ($trashPath !== null) {
                $storage->restore($trashPath, $path);
            }

            throw $exception;
        }

        return redirect(route('staff.contracts.show', $contract).'#contract-attachments')->with('status', 'Contract attachment deleted.');
    }

    private function authorizeAttachmentWrite(Request $request, Contract $contract): Staff
    {
        abort_unless(config('legacy.contracts.attachment_writes_enabled'), 503, 'Contract attachment writes are not enabled for this cutover.');
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleContracts($staff)->whereKey($contract->getKey())->exists(), 403);
        abort_unless($staff->canPerform('edit', 'contracts') || ($staff->canPerform('edit_own', 'contracts') && (int) $contract->addedfrom === (int) $staff->getKey()), 403);

        return $staff;
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'contracts') || $staff->canPerform('view_own', 'contracts'), 403);
    }

    private function visibleContracts(Staff $staff): Builder
    {
        return Contract::query()->when(! $staff->canPerform('view', 'contracts'), fn (Builder $query) => $query->where('addedfrom', $staff->getKey()));
    }
}
