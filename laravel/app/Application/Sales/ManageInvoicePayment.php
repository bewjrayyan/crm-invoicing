<?php

namespace App\Application\Sales;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageInvoicePayment
{
    /** @param array{amount: string, date: string, paymentmode: string, transactionid?: string|null, note?: string|null} $data */
    public function create(Invoice $invoice, Staff $staff, array $data): InvoicePayment
    {
        return DB::connection('legacy')->transaction(function () use ($invoice, $staff, $data): InvoicePayment {
            $locked = $this->lockInvoice((int) $invoice->getKey());
            $this->validatePayment($locked, $data);
            $payment = new InvoicePayment;
            $payment->invoiceid = $locked->getKey();
            $payment->daterecorded = now();
            $this->assign($payment, $data);
            $payment->save();
            $this->refreshStatus($locked, $staff);
            $this->activity($locked, $staff, 'invoice_activity_payment_made_by_staff', [$payment->amount, '#'.$payment->getKey()]);
            $this->audit($staff, 'Payment Recorded [ID:'.$payment->getKey().', Invoice ID:'.$locked->getKey().', Total:'.$payment->amount.']');

            return $payment;
        }, 3);
    }

    /** @param array{amount: string, date: string, paymentmode: string, transactionid?: string|null, note?: string|null} $data */
    public function update(InvoicePayment $payment, Staff $staff, array $data): void
    {
        DB::connection('legacy')->transaction(function () use ($payment, $staff, $data): void {
            $invoice = $this->lockInvoice((int) $payment->invoiceid);
            $existing = InvoicePayment::query()->where('invoiceid', $invoice->getKey())->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $this->assertManual($existing);
            $this->validatePayment($invoice, $data, $existing);
            $this->assign($existing, $data);
            if ($existing->isDirty()) {
                $existing->save();
                $this->refreshStatus($invoice, $staff);
                $this->audit($staff, 'Payment Updated [Number:'.$existing->getKey().']');
            }
        }, 3);
    }

    public function delete(InvoicePayment $payment, Staff $staff): void
    {
        DB::connection('legacy')->transaction(function () use ($payment, $staff): void {
            $invoice = $this->lockInvoice((int) $payment->invoiceid);
            $existing = InvoicePayment::query()->where('invoiceid', $invoice->getKey())->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $this->assertManual($existing);
            $existing->delete();
            $this->refreshStatus($invoice, $staff);
            $this->activity($invoice, $staff, 'invoice_activity_payment_deleted', [$existing->getKey(), $existing->amount]);
            $this->audit($staff, 'Payment Deleted [ID:'.$existing->getKey().', Invoice ID:'.$invoice->getKey().']');
        }, 3);
    }

    private function lockInvoice(int $id): Invoice
    {
        $invoice = Invoice::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        if (in_array((int) $invoice->status, [5, 6], true)) {
            throw ValidationException::withMessages(['amount' => 'Publish or restore this invoice before changing payments.']);
        }

        return $invoice;
    }

    private function assertManual(InvoicePayment $payment): void
    {
        if (! ctype_digit((string) $payment->paymentmode)) {
            throw ValidationException::withMessages(['paymentmode' => 'Gateway payments must be managed through their payment provider.']);
        }
    }

    private function validatePayment(Invoice $invoice, array $data, ?InvoicePayment $existing = null): void
    {
        $mode = PaymentMode::query()->whereKey($data['paymentmode'])->first();
        if (! $mode || ($mode->getKey() != $existing?->paymentmode && (! $mode->active || $mode->expenses_only))) {
            throw ValidationException::withMessages(['paymentmode' => 'Select an active invoice payment mode.']);
        }
        $paid = 0;
        foreach (InvoicePayment::query()->where('invoiceid', $invoice->getKey())
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))->pluck('amount') as $amount) {
            $paid += $this->cents((string) $amount);
        }
        foreach ($invoice->appliedCredits()->pluck('amount') as $amount) {
            $paid += $this->cents((string) $amount);
        }
        $amount = $this->cents($data['amount']);
        if ($amount <= 0 || $amount > $this->cents((string) $invoice->total) - $paid) {
            throw ValidationException::withMessages(['amount' => 'Amount must be positive and cannot exceed the invoice balance.']);
        }
        $reference = trim($data['transactionid'] ?? '');
        if ($reference !== '' && InvoicePayment::query()->where('invoiceid', $invoice->getKey())
            ->where('transactionid', $reference)->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))->exists()) {
            throw ValidationException::withMessages(['transactionid' => 'This transaction reference has already been recorded for this invoice.']);
        }
    }

    private function assign(InvoicePayment $payment, array $data): void
    {
        $payment->amount = $data['amount'];
        $payment->date = $data['date'];
        $payment->paymentmode = $data['paymentmode'];
        $payment->transactionid = trim($data['transactionid'] ?? '');
        $payment->note = nl2br(trim($data['note'] ?? ''));
    }

    /** Caller must hold the invoice row lock inside a legacy database transaction. */
    public function refreshStatus(Invoice $invoice, Staff $staff): void
    {
        $paid = 0;
        foreach ($invoice->payments()->pluck('amount') as $amount) {
            $paid += $this->cents((string) $amount);
        }
        foreach ($invoice->appliedCredits()->pluck('amount') as $amount) {
            $paid += $this->cents((string) $amount);
        }
        $status = $paid >= $this->cents((string) $invoice->total) ? 2
            : ($paid > 0 ? 3 : ($invoice->duedate && $invoice->duedate->toDateString() < now()->toDateString() ? 4 : 1));
        if ((int) $invoice->status !== $status) {
            $original = (int) $invoice->status;
            $invoice->status = $status;
            $invoice->save();
            $this->activity($invoice, $staff, 'invoice_activity_status_updated', ['<original_status>'.$original.'</original_status>', '<new_status>'.$status.'</new_status>']);
            $this->audit($staff, 'Invoice Status Updated [Invoice ID:'.$invoice->getKey().', From:'.$original.' To:'.$status.']');
        }
    }

    private function activity(Invoice $invoice, Staff $staff, string $description, array $data): void
    {
        DB::connection('legacy')->table('sales_activity')->insert([
            'rel_type' => 'invoice', 'rel_id' => $invoice->getKey(), 'description' => $description,
            'additional_data' => serialize($data), 'staffid' => $staff->getKey(),
            'full_name' => trim($staff->firstname.' '.$staff->lastname), 'date' => now(),
        ]);
    }

    private function audit(Staff $staff, string $description): void
    {
        DB::connection('legacy')->table('activity_log')->insert([
            'description' => $description, 'date' => now(), 'staffid' => $staff->getKey(),
        ]);
    }

    private function cents(string $value): int
    {
        if (! preg_match('/^(-?)(\d{1,9})(?:\.(\d{1,2}))?$/', $value, $match)) {
            throw ValidationException::withMessages(['amount' => 'Invalid payment amount.']);
        }

        return ($match[1] === '-' ? -1 : 1) * ((int) $match[2] * 100 + (int) str_pad($match[3] ?? '', 2, '0'));
    }
}
