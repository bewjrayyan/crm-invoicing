<?php

namespace App\Application\Expenses;

use App\Application\Customers\CustomerCustomFields;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Expense;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveExpenseRecord
{
    public function __construct(
        private LegacyClock $clock,
        private LegacyActivityLogger $activity,
        private CustomerCustomFields $customFields,
    ) {}

    /** @param array<string, mixed> $data
     * @param  Collection<int, object>  $fields
     * @param  array<int, string>  $fieldValues
     */
    public function handle(array $data, Staff $staff, Collection $fields, array $fieldValues, ?Expense $expense = null): Expense
    {
        return DB::connection('legacy')->transaction(function () use ($data, $staff, $fields, $fieldValues, $expense): Expense {
            $creating = $expense === null;
            $expense = $creating ? new Expense : Expense::query()->whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($creating) {
                abort_unless($staff->canPerform('create', 'expenses'), 403);
            } else {
                abort_unless($staff->canPerform('view', 'expenses')
                    || ((int) $expense->addedfrom === (int) $staff->getKey()
                        && $staff->canPerform('view_own', 'expenses')), 403);
                abort_unless($staff->canPerform('edit', 'expenses')
                    || ($staff->canPerform('edit_own', 'expenses') && (int) $expense->addedfrom === (int) $staff->getKey()), 403);
                abort_unless($expense->invoiceid === null && ! $expense->recurring
                    && $expense->recurring_from === null, 409, 'Invoiced or recurring expenses cannot be edited in Laravel yet.');
            }
            $clientId = (int) ($data['clientid'] ?? 0);
            $projectId = (int) ($data['project_id'] ?? 0);
            $tax = (int) ($data['tax'] ?? 0);
            $tax2 = (int) ($data['tax2'] ?? 0);
            if ($tax2 !== 0 && ($tax === 0 || $tax === $tax2)) {
                throw ValidationException::withMessages(['tax2' => 'Select a different first tax before adding a second tax.']);
            }
            if ((bool) ($data['billable'] ?? false) && $clientId === 0) {
                throw ValidationException::withMessages(['clientid' => 'A billable expense requires a customer.']);
            }
            if ($projectId !== 0 && ! DB::connection('legacy')->table('projects')
                ->where('id', $projectId)->where('clientid', $clientId)->exists()) {
                throw ValidationException::withMessages(['project_id' => 'The project must belong to the selected customer.']);
            }
            foreach (['expenses_categories' => ['category', (int) $data['category']], 'currencies' => ['currency', (int) $data['currency']]] as $table => [$key, $id]) {
                abort_unless(DB::connection('legacy')->table($table)->where('id', $id)->exists(), 409,
                    ucfirst($key).' changed while the form was open. Reload and try again.');
            }
            if ($clientId !== 0) {
                abort_unless(DB::connection('legacy')->table('clients')->where('userid', $clientId)->exists(), 409);
            }
            foreach ([$tax, $tax2] as $taxId) {
                if ($taxId !== 0) {
                    abort_unless(DB::connection('legacy')->table('taxes')->where('id', $taxId)->exists(), 409);
                }
            }
            $paymentMode = $this->optional($data, 'paymentmode');
            if ($paymentMode !== null && ($creating || $paymentMode !== (string) $expense->paymentmode)) {
                abort_unless(DB::connection('legacy')->table('payment_modes')->where('id', $paymentMode)
                    ->where('invoices_only', '!=', 1)->exists(), 409, 'Payment mode is no longer available.');
            }

            $note = trim((string) ($data['note'] ?? ''));
            $attributes = [
                'category' => (int) $data['category'],
                'currency' => (int) $data['currency'],
                'amount' => $data['amount'],
                'date' => $data['date'],
                'tax' => $tax,
                'tax2' => $tax2,
                'reference_no' => $this->optional($data, 'reference_no'),
                'expense_name' => $this->optional($data, 'expense_name'),
                'note' => $note === '' ? null : nl2br(e($note)),
                'clientid' => $clientId,
                'project_id' => $projectId,
                'billable' => (bool) ($data['billable'] ?? false),
                'paymentmode' => $paymentMode,
            ];
            if ($creating) {
                $attributes += [
                    'addedfrom' => $staff->getKey(),
                    'dateadded' => $this->clock->now()->toDateTimeString(),
                    'recurring' => 0,
                    'repeat_every' => null,
                    'recurring_type' => null,
                    'cycles' => 0,
                    'total_cycles' => 0,
                    'custom_recurring' => 0,
                    'create_invoice_billable' => 0,
                    'send_invoice_to_customer' => 0,
                ];
            }
            $expense->forceFill($attributes);
            $changed = $expense->isDirty();
            $expense->save();
            $fieldsChanged = $this->customFields->saveForExpense((int) $expense->getKey(), $staff, $fields, $fieldValues);
            if ($creating || $changed || $fieldsChanged) {
                $this->activity->record(($creating ? 'New Expense Added' : 'Expense Updated').' ['.$expense->getKey().']', $staff);
            }

            return $expense;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function optional(array $data, string $key): ?string
    {
        $value = trim((string) ($data[$key] ?? ''));

        return $value === '' ? null : $value;
    }
}
