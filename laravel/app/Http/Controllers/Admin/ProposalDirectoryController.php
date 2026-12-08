<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\LegacyOption;
use App\Models\Proposal;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProposalDirectoryController extends Controller
{
    public function index(Request $request, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3, 4, 5, 6])],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $proposals = $this->visibleProposals($staff)
            ->with(['currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('subject', 'like', '%'.$search.'%')->orWhere('proposal_to', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $query->orWhereKey((int) $search);
                }
            }))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $prefix = $this->option('proposal_number_prefix', 'PRO-');
        $padding = (int) $this->option('number_padding_prefixes', '4');
        $removeZeroDecimals = $this->option('remove_decimals_on_zero', '0') === '1';
        $baseCurrency = Currency::query()->where('isdefault', 1)->first();

        return view('admin.proposals.index', compact('proposals', 'presentation', 'prefix', 'padding', 'removeZeroDecimals', 'baseCurrency', 'search', 'status'));
    }

    public function show(Request $request, Proposal $proposal, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleProposals($staff)->whereKey($proposal->getKey())->exists(), 403);
        $proposal->load(['currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement', 'assignee:staffid,firstname,lastname', 'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id')]);
        $prefix = $this->option('proposal_number_prefix', 'PRO-');
        $padding = (int) $this->option('number_padding_prefixes', '4');
        $removeZeroDecimals = $this->option('remove_decimals_on_zero', '0') === '1';
        $currency = (int) $proposal->currency === 0 ? Currency::query()->where('isdefault', 1)->first() : $proposal->currencyRecord;

        return view('admin.proposals.show', compact('proposal', 'presentation', 'prefix', 'padding', 'removeZeroDecimals', 'currency'));
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'proposals') || $staff->canPerform('view_own', 'proposals') || $this->assignedVisible(), 403);
    }

    private function visibleProposals(Staff $staff): Builder
    {
        $query = Proposal::query();
        if ($staff->canPerform('view', 'proposals')) {
            return $query;
        }

        $own = $staff->canPerform('view_own', 'proposals');
        $assigned = $this->assignedVisible();

        return $query->where(function (Builder $query) use ($staff, $own, $assigned): void {
            if ($own) {
                $query->where('addedfrom', $staff->getKey());
            }
            if ($assigned) {
                $query->{$own ? 'orWhere' : 'where'}('assigned', $staff->getKey());
            }
        });
    }

    private function assignedVisible(): bool
    {
        return $this->option('allow_staff_view_proposals_assigned', '0') === '1';
    }

    private function option(string $name, string $default): string
    {
        return (string) (LegacyOption::query()->where('name', $name)->value('value') ?? $default);
    }
}
