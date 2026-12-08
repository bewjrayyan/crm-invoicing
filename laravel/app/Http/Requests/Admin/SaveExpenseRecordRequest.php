<?php

namespace App\Http\Requests\Admin;

use App\Models\Expense;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SaveExpenseRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->user('staff');
        if (! $staff instanceof Staff || $staff->is_not_staff) {
            return false;
        }

        $expense = $this->route('expense');
        if (! $expense instanceof Expense) {
            return $staff->canPerform('create', 'expenses');
        }

        $visible = $staff->canPerform('view', 'expenses')
            || ((int) $expense->addedfrom === (int) $staff->getKey() && $staff->canPerform('view_own', 'expenses'));

        return $visible && ($staff->canPerform('edit', 'expenses')
            || ($staff->canPerform('edit_own', 'expenses') && (int) $expense->addedfrom === (int) $staff->getKey()));
    }

    public function rules(): array
    {
        $expense = $this->route('expense');
        $paymentModes = DB::connection('legacy')->table('payment_modes')
            ->where('invoices_only', '!=', 1)->pluck('id')->map(fn ($id): string => (string) $id)->all();
        if ($expense instanceof Expense && $expense->paymentmode !== null) {
            $paymentModes[] = (string) $expense->paymentmode;
        }

        return [
            'category' => ['required', 'integer', Rule::exists('legacy.expenses_categories', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99', 'decimal:0,2'],
            'currency' => ['required', 'integer', Rule::exists('legacy.currencies', 'id')],
            'tax' => ['nullable', 'integer', Rule::exists('legacy.taxes', 'id')],
            'tax2' => ['nullable', 'integer', 'different:tax', Rule::exists('legacy.taxes', 'id')],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'expense_name' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:50000'],
            'clientid' => ['required_if:billable,1', 'nullable', 'integer', Rule::exists('legacy.clients', 'userid')],
            'project_id' => ['nullable', 'integer', Rule::exists('legacy.projects', 'id')
                ->where('clientid', $this->input('clientid') ?: 0)],
            'billable' => ['sometimes', 'boolean'],
            'paymentmode' => ['nullable', 'string', 'max:50', Rule::in($paymentModes)],
            'custom_fields' => ['sometimes', 'array'],
            'repeat_every' => ['prohibited'],
            'recurring' => ['prohibited'],
            'invoiceid' => ['prohibited'],
        ];
    }
}
