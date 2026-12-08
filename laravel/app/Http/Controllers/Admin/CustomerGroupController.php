<?php

namespace App\Http\Controllers\Admin;

use App\Application\Customers\DeleteCustomerGroup;
use App\Application\Customers\ManageCustomerGroup;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageCustomerGroupRequest;
use App\Models\CustomerGroup;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerGroupController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $groups = CustomerGroup::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->paginate(25)->withQueryString();
        $membershipCounts = DB::connection('legacy')->table('customer_groups')
            ->whereIn('groupid', $groups->getCollection()->modelKeys())
            ->selectRaw('groupid, COUNT(*) aggregate')->groupBy('groupid')->pluck('aggregate', 'groupid');

        return view('admin.customer-groups.index', [
            'groups' => $groups,
            'membershipCounts' => $membershipCounts,
            'search' => $search,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    public function manage(ManageCustomerGroupRequest $request, ManageCustomerGroup $manage): RedirectResponse|JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        [$result, $group] = $manage->handle($request->string('name')->toString(), $staff, $id > 0 ? CustomerGroup::query()->findOrFail($id) : null);
        $message = $result === MutationResult::Created ? 'Customer group added successfully.' : 'Customer group updated successfully.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'id' => $group->getKey(), 'name' => $group->name]);
        }

        return to_route('staff.customer-groups.index')->with('status', $message);
    }

    public function destroy(Request $request, CustomerGroup $customerGroup, DeleteCustomerGroup $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $delete->handle($customerGroup, $staff);

        return to_route('staff.customer-groups.index')->with('status', 'Customer group deleted.');
    }
}
