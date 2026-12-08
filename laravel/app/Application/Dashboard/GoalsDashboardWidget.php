<?php

namespace App\Application\Dashboard;

use App\Application\Goals\GoalNotificationCandidateReport;
use App\Application\Goals\SaveGoalRecord;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

final class GoalsDashboardWidget
{
    private const TYPE_FEATURES = [
        1 => 'invoices',
        8 => 'invoices',
        2 => null,
        3 => 'customers',
        4 => 'customers',
        5 => 'contracts',
        7 => 'contracts',
        6 => 'estimates',
    ];

    public function __construct(private readonly GoalNotificationCandidateReport $report) {}

    /**
     * @return list<array{type_id: int, type: string, subject: string, total: float, percent: float, percent_label: string}>
     */
    public function for(Staff $staff): array
    {
        if ($staff->is_not_staff || ! Schema::connection('legacy')->hasTable('goals')) {
            return [];
        }

        $visibleTypes = [];
        foreach (self::TYPE_FEATURES as $type => $feature) {
            if (array_key_exists($type, SaveGoalRecord::TYPES) && ($feature === null || $staff->canPerform('view', $feature))) {
                $visibleTypes[] = $type;
            }
        }

        if ($visibleTypes === []) {
            return [];
        }

        $goals = DB::connection('legacy')->table('goals')
            ->where('notified', 0)
            ->whereIn('goal_type', $visibleTypes)
            ->orderBy('end_date')
            ->orderBy('id')
            ->get();

        if ($goals->isEmpty()) {
            return [];
        }

        $date = $this->report->legacyToday();

        return $goals->map(function (object $goal) use ($date): array {
            $type = (int) $goal->goal_type;
            $progress = $this->report->forGoal($goal, $date);

            if ($progress['total'] === null) {
                throw new LogicException('A dashboard-visible goal type has no progress calculation.');
            }

            return [
                'type_id' => $type,
                'type' => SaveGoalRecord::TYPES[$type],
                'subject' => (string) $goal->subject,
                'total' => $progress['total'],
                'percent' => $progress['percent'],
                'percent_label' => $progress['percent'] >= 100
                    ? '100'
                    : number_format($progress['percent'], 2, '.', ''),
            ];
        })->all();
    }
}
