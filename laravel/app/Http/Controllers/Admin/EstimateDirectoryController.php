<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class EstimateDirectoryController extends Controller
{
    public function index(Request $request, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3, 4, 5])],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;
        $estimates = $this->visibleEstimates($staff)
            ->with(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('formatted_number', 'like', '%'.$search.'%')->orWhere('reference_no', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $query->orWhere('number', (int) $search);
                }
            }))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($clientId !== null, fn (Builder $query) => $query->where('clientid', $clientId))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();

        return view('admin.estimates.index', compact('estimates', 'presentation', 'padding', 'removeZeroDecimals', 'search', 'status', 'clientId'));
    }

    public function show(Request $request, Estimate $estimate, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleEstimates($staff)->whereKey($estimate->getKey())->exists(), 403);
        $estimate->load(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement', 'saleAgent:staffid,firstname,lastname', 'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id')]);
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();

        return view('admin.estimates.show', compact('estimate', 'presentation', 'padding', 'removeZeroDecimals'));
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'estimates') || $staff->canPerform('view_own', 'estimates') || $this->assignedVisible(), 403);
    }

    private function visibleEstimates(Staff $staff): Builder
    {
        $query = Estimate::query();
        if ($staff->canPerform('view', 'estimates')) {
            return $query;
        }

        $own = $staff->canPerform('view_own', 'estimates');
        $assigned = $this->assignedVisible();

        return $query->where(function (Builder $query) use ($staff, $own, $assigned): void {
            if ($own) {
                $query->where('addedfrom', $staff->getKey());
            }
            if ($assigned) {
                $query->{$own ? 'orWhere' : 'where'}('sale_agent', $staff->getKey());
            }
        });
    }

    private function assignedVisible(): bool
    {
        return LegacyOption::query()->where('name', 'allow_staff_view_estimates_assigned')->value('value') === '1';
    }

    private function padding(): int
    {
        return (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4);
    }

    private function removeZeroDecimals(): bool
    {
        return LegacyOption::query()->where('name', 'remove_decimals_on_zero')->value('value') === '1';
    }
}
