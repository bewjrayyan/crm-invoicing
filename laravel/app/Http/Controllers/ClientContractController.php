<?php

namespace App\Http\Controllers;

use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contact;
use App\Models\Contract;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientContractController extends Controller
{
    public function index(Request $request): View
    {
        $contact = $this->authorizedContact($request);
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        $contracts = $this->visibleContracts($contact)
            ->with('contractType:id,name')
            ->when($search !== '', fn (Builder $query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->orderByDesc('dateadded')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('client.contracts.index', compact('contracts', 'search'));
    }

    public function show(Request $request, Contract $contract, LegacyHtmlPurifier $purifier, PrivateAttachmentStorage $storage): View
    {
        $this->authorizeContract($request, $contract);
        $contract->load(['customer:userid,company', 'contractType:id,name']);
        $attachments = DB::connection('legacy')->table('files')
            ->where('rel_type', 'contract')->where('rel_id', $contract->getKey())
            ->where('visible_to_customer', 1)->orderByDesc('id')->limit(100)
            ->get(['id', 'file_name', 'external']);
        $downloadableIds = $attachments
            ->filter(fn (object $file) => $storage->path('contracts', (int) $contract->getKey(), $file) !== null)
            ->pluck('id')->all();

        return view('client.contracts.show', [
            'contract' => $contract,
            'safeContent' => $purifier->purify((string) $contract->content),
            'attachments' => $attachments,
            'downloadableIds' => $downloadableIds,
        ]);
    }

    public function downloadAttachment(Request $request, Contract $contract, int $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        $this->authorizeContract($request, $contract);
        $file = DB::connection('legacy')->table('files')
            ->where('id', $attachment)->where('rel_type', 'contract')
            ->where('rel_id', $contract->getKey())->where('visible_to_customer', 1)
            ->first(['file_name', 'external']);
        abort_unless($file !== null, 404);
        $path = $storage->path('contracts', (int) $contract->getKey(), $file);
        abort_unless($path !== null, 404);

        $response = response()->download($path, $file->file_name, [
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
            ->where('userid', $contact->getKey())->where('permission_id', 3)->exists(), 403);

        return $contact;
    }

    private function authorizeContract(Request $request, Contract $contract): void
    {
        $contact = $this->authorizedContact($request);
        abort_unless($this->visibleContracts($contact)->whereKey($contract->getKey())->exists(), 404);
    }

    private function visibleContracts(Contact $contact): Builder
    {
        return Contract::query()->where('client', $contact->userid)
            ->where('not_visible_to_client', 0)->where('trash', 0);
    }
}
