<?php

namespace App\Application\Sales;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\LegacyOption;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplyInvoiceCredit
{
    public function __construct(private readonly ManageInvoicePayment $payments) {}

    public function apply(CreditNote $note, int $invoiceId, string $amount, Staff $staff): void
    {
        DB::connection('legacy')->transaction(function () use ($note, $invoiceId, $amount, $staff): void {
            $credit = CreditNote::query()->whereKey($note->getKey())->lockForUpdate()->firstOrFail();
            $invoice = Invoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            abort_unless($staff->canPerform('edit', 'credit_notes')
                && ($staff->canPerform('view', 'credit_notes') || ($staff->canPerform('view_own', 'credit_notes') && (int) $credit->addedfrom === (int) $staff->getKey())), 403);
            $assigned = LegacyOption::query()->where('name', 'allow_staff_view_invoices_assigned')->value('value') === '1';
            abort_unless($staff->canPerform('view', 'invoices')
                || ($staff->canPerform('view_own', 'invoices') && (int) $invoice->addedfrom === (int) $staff->getKey())
                || ($assigned && (int) $invoice->sale_agent === (int) $staff->getKey()), 403);
            if ($credit->status === 3 || in_array($invoice->status, [5, 6], true)
                || (int) $credit->clientid !== (int) $invoice->clientid || (int) $credit->currency !== (int) $invoice->currency) {
                throw ValidationException::withMessages(['invoice_id' => 'Choose a published invoice for the same customer and currency, and a non-void credit note.']);
            }
            $used = $this->sum($credit->appliedCredits()->pluck('amount')) + $this->sum($credit->refunds()->pluck('amount'));
            $balance = $this->cents((string) $invoice->total) - $this->sum($invoice->payments()->pluck('amount')) - $this->sum($invoice->appliedCredits()->pluck('amount'));
            $requested = $this->cents($amount);
            if ($requested < 1 || $requested > $balance || $requested > $this->cents((string) $credit->total) - $used) {
                throw ValidationException::withMessages(['amount' => 'Amount must be positive and cannot exceed the available credit or invoice balance.']);
            }
            DB::connection('legacy')->table('credits')->insert([
                'credit_id' => $credit->getKey(), 'invoice_id' => $invoice->getKey(), 'amount' => $amount,
                'staff_id' => $staff->getKey(), 'date' => now()->toDateString(), 'date_applied' => now(),
            ]);
            $credit->status = $used + $requested === $this->cents((string) $credit->total) ? 2 : 1;
            $credit->save();
            $this->payments->refreshStatus($invoice, $staff);
            DB::connection('legacy')->table('sales_activity')->insert([
                'rel_type' => 'invoice', 'rel_id' => $invoice->getKey(), 'description' => 'invoice_activity_applied_credits',
                'additional_data' => serialize([$amount, 'Credit #'.$credit->getKey()]),
                'staffid' => $staff->getKey(), 'full_name' => trim($staff->firstname.' '.$staff->lastname), 'date' => now(),
            ]);
            DB::connection('legacy')->table('activity_log')->insert([
                'description' => 'Credit Applied to Invoice [ Invoice ID: '.$invoice->getKey().', Credit ID: '.$credit->getKey().' ]',
                'date' => now(), 'staffid' => $staff->getKey(),
            ]);
        }, 3);
    }

    private function sum(iterable $values): int
    {
        $total = 0;
        foreach ($values as $value) {
            $total += $this->cents((string) $value);
        }

        return $total;
    }

    private function cents(string $value): int
    {
        if (! preg_match('/^(-?)(\d{1,11})(?:\.(\d{1,2}))?$/', $value, $match)) {
            throw ValidationException::withMessages(['amount' => 'Invalid monetary amount.']);
        }

        return ($match[1] === '-' ? -1 : 1) * ((int) $match[2] * 100 + (int) str_pad($match[3] ?? '', 2, '0'));
    }
}
