<?php

namespace App\Application\Goals;

use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SaveGoalRecord
{
    public const TYPES = [
        1 => 'Total income',
        8 => 'Invoiced amount',
        2 => 'Converted leads',
        3 => 'New customers excluding lead conversions',
        4 => 'New customers including lead conversions',
        5 => 'Contracts by creation date',
        7 => 'Contracts by start date',
        6 => 'Estimates converted to invoices',
    ];

    /** @param array<string, mixed> $input */
    public function save(Staff $staff, array $input, ?int $id = null): int
    {
        return DB::connection('legacy')->transaction(function () use ($staff, $input, $id): int {
            $database = DB::connection('legacy');
            $goal = $id === null ? null : $database->table('goals')->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $goal === null, 404);
            abort_if($goal !== null && ! array_key_exists((int) $goal->goal_type, self::TYPES), 409, 'This goal type requires its original module.');
            $data = Validator::make($input, [
                'subject' => ['required', 'string', 'max:400'],
                'description' => ['nullable', 'string', 'max:10000'],
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'goal_type' => ['required', 'integer', Rule::in(array_keys(self::TYPES))],
                'achievement' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'staff_id' => ['nullable', 'integer', 'min:0'],
                'contract_type' => ['nullable', 'integer', 'min:0'],
                'notify_when_fail' => ['sometimes', 'boolean'],
                'notify_when_achieve' => ['sometimes', 'boolean'],
                'acknowledge_notifications' => ['accepted'],
            ])->validate();
            $staffId = (int) ($data['staff_id'] ?? 0);
            $contractType = in_array((int) $data['goal_type'], [5, 7], true) ? (int) ($data['contract_type'] ?? 0) : 0;
            Validator::make(['staff_id' => $staffId, 'contract_type' => $contractType], [
                'staff_id' => $staffId === 0 ? [] : [Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)],
                'contract_type' => in_array((int) $data['goal_type'], [5, 7], true) ? ['integer', 'min:1', Rule::exists('legacy.contracts_types', 'id')] : [],
            ])->validate();
            $values = [
                'subject' => trim($data['subject']),
                'description' => $data['description'] ?? '',
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'goal_type' => (int) $data['goal_type'],
                'achievement' => (int) $data['achievement'],
                'staff_id' => $staffId,
                'contract_type' => $contractType,
                'notify_when_fail' => (int) ($data['notify_when_fail'] ?? 0),
                'notify_when_achieve' => (int) ($data['notify_when_achieve'] ?? 0),
            ];
            if ($goal === null) {
                $id = $database->table('goals')->insertGetId($values + ['notified' => 0]);
            } else {
                if ((int) $goal->notified === 1 && $data['end_date'] > app(LegacyClock::class)->now()->toDateString()) {
                    $values['notified'] = 0;
                }
                $database->table('goals')->where('id', $id)->update($values);
            }
            $this->log($staff, ($goal === null ? 'New Goal Added' : 'Goal Updated').' [ID:'.$id.']');

            return $id;
        }, 3);
    }

    public function delete(Staff $staff, int $id): void
    {
        DB::connection('legacy')->transaction(function () use ($staff, $id): void {
            $goal = DB::connection('legacy')->table('goals')->where('id', $id)->lockForUpdate()->first();
            abort_if($goal === null, 404);
            abort_unless(array_key_exists((int) $goal->goal_type, self::TYPES), 409, 'This goal type requires its original module.');
            DB::connection('legacy')->table('goals')->where('id', $id)->delete();
            $this->log($staff, 'Goal Deleted [ID:'.$id.']');
        }, 3);
    }

    private function log(Staff $staff, string $description): void
    {
        DB::connection('legacy')->table('activity_log')->insert([
            'description' => $description,
            'staffid' => (string) $staff->getKey(),
            'date' => app(LegacyClock::class)->now()->toDateTimeString(),
        ]);
    }
}
