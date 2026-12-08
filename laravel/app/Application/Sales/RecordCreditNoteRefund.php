<?php

namespace App\Application\Sales;

use App\Models\CreditNote;
use App\Models\CreditNoteRefund;
use App\Models\InvoiceAppliedCredit;
use App\Models\PaymentMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordCreditNoteRefund
{
    /** @param array{amount: string, refunded_on: string, payment_mode: string, note?: string|null} $data */
    public function create(CreditNote $creditNote, int $staffId, array $data): void
    {
        DB::connection('legacy')->transaction(function () use ($creditNote, $staffId, $data): void {
            $locked = $this->lockNote($creditNote);
            $this->assertPaymentMode($data['payment_mode']);
            $this->assertAvailable($locked, $this->cents($data['amount']));

            $refund = new CreditNoteRefund;
            $refund->credit_note_id = $locked->getKey();
            $refund->staff_id = $staffId;
            $refund->created_at = now();
            $this->assignFields($refund, $data);
            $refund->save();

            $this->updateStatus($locked);
        }, 3);
    }

    /** @param array{amount: string, refunded_on: string, payment_mode: string, note?: string|null} $data */
    public function update(CreditNote $creditNote, CreditNoteRefund $refund, array $data): void
    {
        DB::connection('legacy')->transaction(function () use ($creditNote, $refund, $data): void {
            $locked = $this->lockNote($creditNote);
            $existing = CreditNoteRefund::query()->where('credit_note_id', $locked->getKey())
                ->whereKey($refund->getKey())->firstOrFail();
            $this->assertPaymentMode($data['payment_mode'], (string) $existing->payment_mode);
            $this->assertAvailable($locked, $this->cents($data['amount']), $existing->getKey());
            $this->assignFields($existing, $data);
            $existing->save();

            $this->updateStatus($locked);
        }, 3);
    }

    public function delete(CreditNote $creditNote, CreditNoteRefund $refund): void
    {
        DB::connection('legacy')->transaction(function () use ($creditNote, $refund): void {
            $locked = $this->lockNote($creditNote);
            $existing = CreditNoteRefund::query()->where('credit_note_id', $locked->getKey())
                ->whereKey($refund->getKey())->firstOrFail();
            $existing->delete();
            $this->updateStatus($locked);
        }, 3);
    }

    private function lockNote(CreditNote $creditNote): CreditNote
    {
        $locked = CreditNote::query()->whereKey($creditNote->getKey())->lockForUpdate()->firstOrFail();
        if ((int) $locked->status === 3) {
            throw ValidationException::withMessages(['amount' => 'Void credit notes cannot be refunded.']);
        }

        return $locked;
    }

    private function assertPaymentMode(string $mode, ?string $existing = null): void
    {
        if ($mode === $existing) {
            return;
        }

        if (! PaymentMode::query()->whereKey($mode)->where('active', 1)->where('expenses_only', 0)->exists()) {
            throw ValidationException::withMessages(['payment_mode' => 'Choose an active refund payment mode.']);
        }
    }

    private function assertAvailable(CreditNote $note, int $requested, ?int $excludedRefund = null): void
    {
        $used = 0;
        foreach (InvoiceAppliedCredit::query()->where('credit_id', $note->getKey())->pluck('amount') as $amount) {
            $used += $this->cents((string) $amount);
        }
        foreach (CreditNoteRefund::query()->where('credit_note_id', $note->getKey())
            ->when($excludedRefund !== null, fn ($query) => $query->whereKeyNot($excludedRefund))->pluck('amount') as $amount) {
            $used += $this->cents((string) $amount);
        }

        if ($requested < 1 || $requested > $this->cents((string) $note->total) - $used) {
            throw ValidationException::withMessages(['amount' => 'Refund amount must be greater than zero and cannot exceed the remaining credit.']);
        }
    }

    private function updateStatus(CreditNote $note): void
    {
        $used = 0;
        foreach (InvoiceAppliedCredit::query()->where('credit_id', $note->getKey())->pluck('amount') as $amount) {
            $used += $this->cents((string) $amount);
        }
        foreach (CreditNoteRefund::query()->where('credit_note_id', $note->getKey())->pluck('amount') as $amount) {
            $used += $this->cents((string) $amount);
        }

        $note->status = $used > 0 && $used === $this->cents((string) $note->total) ? 2 : 1;
        $note->save();
    }

    /** @param array{amount: string, refunded_on: string, payment_mode: string, note?: string|null} $data */
    private function assignFields(CreditNoteRefund $refund, array $data): void
    {
        $refund->refunded_on = $data['refunded_on'];
        $refund->payment_mode = $data['payment_mode'];
        $refund->amount = $data['amount'];
        $refund->note = nl2br(trim($data['note'] ?? ''));
    }

    private function cents(string $amount): int
    {
        if (! preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Invalid stored monetary amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
