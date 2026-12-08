<?php

namespace App\Http\Controllers\Admin;

use App\Application\ReferenceData\DeleteContractType;
use App\Application\ReferenceData\ManageContractType;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageContractTypeRequest;
use App\Models\ContractType;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ContractTypeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $contractTypes = ContractType::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();
        $contractCounts = DB::connection('legacy')->table('contracts')
            ->whereIn('contract_type', $contractTypes->getCollection()->modelKeys())
            ->selectRaw('contract_type, COUNT(*) AS aggregate')
            ->groupBy('contract_type')
            ->pluck('aggregate', 'contract_type');

        return view('admin.contract-types.index', [
            'contractCounts' => $contractCounts,
            'contractTypes' => $contractTypes,
            'search' => $search,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled')
                && ! config('legacy.database.read_only'),
        ]);
    }

    public function manage(
        ManageContractTypeRequest $request,
        ManageContractType $manageContractType,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $contractTypeId = $request->integer('id');
        $contractType = $contractTypeId > 0
            ? ContractType::query()->findOrFail($contractTypeId)
            : null;
        $result = $manageContractType->handle(
            $request->string('name')->toString(),
            $staff,
            $contractType,
        );

        return to_route('staff.contract-types.index')->with(
            'status',
            $result === MutationResult::Created
                ? 'Contract type added successfully.'
                : 'Contract type updated successfully.',
        );
    }

    public function destroy(
        Request $request,
        ContractType $contractType,
        DeleteContractType $deleteContractType,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $result = $deleteContractType->handle($contractType, $staff);

        return match ($result) {
            MutationResult::Deleted => to_route('staff.contract-types.index')->with('status', 'Contract type deleted.'),
            MutationResult::Referenced => to_route('staff.contract-types.index')->withErrors([
                'contract_type' => 'This contract type is referenced by a contract and cannot be deleted.',
            ]),
            default => to_route('staff.contract-types.index'),
        };
    }
}
