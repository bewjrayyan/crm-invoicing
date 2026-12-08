<?php

namespace App\Http\Controllers\Admin;

use App\Application\PaymentModes\DeletePaymentMode;
use App\Application\PaymentModes\ManagePaymentMode;
use App\Application\PaymentModes\SetPaymentModeActive;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManagePaymentModeRequest;
use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PaymentModeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $paymentModes = PaymentMode::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();
        $ids = $paymentModes->getCollection()->modelKeys();
        $invoiceCounts = DB::connection('legacy')->table('invoicepaymentrecords')
            ->whereIn('paymentmode', $ids)
            ->selectRaw('paymentmode, COUNT(*) AS aggregate')
            ->groupBy('paymentmode')
            ->pluck('aggregate', 'paymentmode');
        $expenseCounts = DB::connection('legacy')->table('expenses')
            ->whereIn('paymentmode', $ids)
            ->selectRaw('paymentmode, COUNT(*) AS aggregate')
            ->groupBy('paymentmode')
            ->pluck('aggregate', 'paymentmode');

        return view('admin.payment-modes.index', [
            'expenseCounts' => $expenseCounts,
            'invoiceCounts' => $invoiceCounts,
            'paymentModes' => $paymentModes,
            'search' => $search,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled')
                && ! config('legacy.database.read_only'),
        ]);
    }

    public function manage(ManagePaymentModeRequest $request, ManagePaymentMode $manage): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('paymentmodeid');
        $paymentMode = $id > 0 ? PaymentMode::query()->findOrFail($id) : null;
        $result = $manage->handle($request->validated(), $staff, $paymentMode);

        return to_route('staff.payment-modes.index')->with(
            'status',
            $result === MutationResult::Created ? 'Payment mode added successfully.' : 'Payment mode updated successfully.',
        );
    }

    public function setActive(
        Request $request,
        PaymentMode $paymentMode,
        SetPaymentModeActive $setActive,
    ): RedirectResponse {
        $validated = $request->validate(['active' => ['required', 'boolean']]);
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $setActive->handle($paymentMode, (bool) $validated['active'], $staff);

        return to_route('staff.payment-modes.index')->with('status', 'Payment mode status updated.');
    }

    public function destroy(
        Request $request,
        PaymentMode $paymentMode,
        DeletePaymentMode $delete,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($paymentMode, $staff) === MutationResult::Referenced) {
            return to_route('staff.payment-modes.index')->withErrors([
                'payment_mode' => 'This payment mode is referenced by a payment or expense and cannot be deleted.',
            ]);
        }

        return to_route('staff.payment-modes.index')->with('status', 'Payment mode deleted.');
    }
}
