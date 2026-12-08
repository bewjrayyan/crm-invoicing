<?php

namespace App\Application\Expenses;

use App\Models\Expense;
use App\Models\Staff;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class CopyExpense
{
    public function copy(Expense $source, Staff $staff): int
    {
        return DB::connection('legacy')->transaction(function () use ($source, $staff): int {
            $original = Expense::query()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
            $data = Arr::except($original->getAttributes(), ['id', 'invoiceid', 'recurring_from']);
            $data['addedfrom'] = $staff->getKey();
            $data['dateadded'] = now()->format('Y-m-d H:i:s');
            $data['last_recurring_date'] = null;
            $data['total_cycles'] = 0;

            $copyId = DB::connection('legacy')->table('expenses')->insertGetId($data);
            $fields = DB::connection('legacy')->table('customfields')
                ->where('fieldto', 'expenses')->where('active', 1)
                ->when(! $staff->isAdministrator(), fn ($query) => $query->where('only_admin', 0))
                ->pluck('id');

            foreach ($fields as $fieldId) {
                $value = DB::connection('legacy')->table('customfieldsvalues')
                    ->where('relid', $original->getKey())->where('fieldid', $fieldId)
                    ->where('fieldto', 'expenses')->value('value');
                if ($value !== null && $value !== '') {
                    DB::connection('legacy')->table('customfieldsvalues')->insert([
                        'relid' => $copyId, 'fieldid' => $fieldId,
                        'fieldto' => 'expenses', 'value' => $value,
                    ]);
                }
            }

            DB::connection('legacy')->table('activity_log')->insert([
                'description' => 'Expense Copied [ExpenseID'.$original->getKey().', NewExpenseID: '.$copyId.']',
                'date' => now()->format('Y-m-d H:i:s'),
                'staffid' => trim($staff->firstname.' '.$staff->lastname),
            ]);

            return $copyId;
        }, 3);
    }
}
