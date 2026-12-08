<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\RecordCreditNoteRefund;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\CreditNoteRefund;
use App\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CreditNoteRefundController extends Controller
{
    public function store(Request $request, CreditNote $creditNote, RecordCreditNoteRefund $recorder): RedirectResponse
    {
        $staff = $this->authorizeWrite($request, 'edit');
        $recorder->create($creditNote, (int) $staff->getKey(), $this->validatedData($request));

        return redirect()->route('staff.credit-notes.show', $creditNote)->with('status', 'Refund recorded.');
    }

    public function update(Request $request, CreditNote $creditNote, CreditNoteRefund $refund, RecordCreditNoteRefund $recorder): RedirectResponse
    {
        $this->authorizeWrite($request, 'edit');
        $recorder->update($creditNote, $refund, $this->validatedData($request));

        return redirect()->route('staff.credit-notes.show', $creditNote)->with('status', 'Refund updated.');
    }

    public function destroy(Request $request, CreditNote $creditNote, CreditNoteRefund $refund, RecordCreditNoteRefund $recorder): RedirectResponse
    {
        $this->authorizeWrite($request, 'delete');
        $recorder->delete($creditNote, $refund);

        return redirect()->route('staff.credit-notes.show', $creditNote)->with('status', 'Refund deleted.');
    }

    private function authorizeWrite(Request $request, string $capability): Staff
    {
        abort_unless(config('legacy.sales.refunds_enabled'), 503, 'Credit note refunds are not yet enabled for this cutover.');

        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->canPerform($capability, 'credit_notes'), 403);

        return $staff;
    }

    /** @return array{amount: string, refunded_on: string, payment_mode: string, note?: string|null} */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'amount' => ['required', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
            'refunded_on' => ['required', 'date_format:Y-m-d'],
            'payment_mode' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:10000'],
        ]);
    }
}
