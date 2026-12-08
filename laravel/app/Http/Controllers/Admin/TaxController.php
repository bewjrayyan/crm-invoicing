<?php

namespace App\Http\Controllers\Admin;

use App\Application\ReferenceData\DeleteTax;
use App\Application\ReferenceData\ManageTax;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageTaxRequest;
use App\Models\Staff;
use App\Models\Tax;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class TaxController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $taxes = Tax::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('taxrate')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.taxes.index', [
            'search' => $search,
            'taxes' => $taxes,
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function manage(ManageTaxRequest $request, ManageTax $manageTax): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $taxId = $request->integer('taxid');
        $tax = $taxId > 0 ? Tax::query()->findOrFail($taxId) : null;
        $result = $manageTax->handle(
            $request->safe()->only(['name', 'taxrate']),
            $staff,
            $tax,
        );

        return match ($result) {
            MutationResult::Created => to_route('staff.taxes.index')->with('status', 'Tax added successfully.'),
            MutationResult::Updated => to_route('staff.taxes.index')->with('status', 'Tax updated successfully.'),
            MutationResult::ExpenseReferenced => to_route('staff.taxes.index')->withErrors([
                'tax' => 'A tax used by expenses cannot be edited.',
            ]),
            default => to_route('staff.taxes.index'),
        };
    }

    public function destroy(Request $request, Tax $tax, DeleteTax $deleteTax): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $result = $deleteTax->handle($tax, $staff);

        return match ($result) {
            MutationResult::Deleted => to_route('staff.taxes.index')->with('status', 'Tax deleted.'),
            MutationResult::Referenced => to_route('staff.taxes.index')->withErrors([
                'tax' => 'This tax is referenced by another record and cannot be deleted.',
            ]),
            default => to_route('staff.taxes.index'),
        };
    }

    public function nameExists(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'taxid' => ['nullable', 'integer'],
        ]);

        $exists = Tax::query()
            ->where('name', $request->string('name')->trim()->toString())
            ->when($request->integer('taxid') > 0, fn ($query) => $query->whereKeyNot($request->integer('taxid')))
            ->exists();

        return response()->json(! $exists);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }
}
