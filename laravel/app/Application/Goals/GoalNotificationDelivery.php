<?php

namespace App\Application\Goals;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

final class GoalNotificationDelivery
{
    public function __construct(private readonly GoalNotificationCandidateReport $report) {}

    /** @return array{notified_goals: int, notifications: int, marked_without_notification: int, skipped: int} */
    public function deliver(CarbonImmutable $date): array
    {
        $connection = DB::connection('legacy');
        $goalIds = $connection->table('goals')->where('notified', 0)->orderBy('id')->pluck('id');
        $results = ['notified_goals' => 0, 'notifications' => 0, 'marked_without_notification' => 0, 'skipped' => 0];

        foreach ($goalIds as $goalId) {
            $result = $connection->transaction(function () use ($connection, $date, $goalId): array {
                $goal = $connection->table('goals')->where('id', $goalId)->lockForUpdate()->first();
                if ($goal === null || (int) $goal->notified !== 0) {
                    return ['status' => 'skipped', 'notifications' => 0];
                }

                $candidate = $this->report->forGoal($goal, $date);
                $notificationDescription = match ($candidate['decision']) {
                    'notify_success' => 'not_goal_message_success',
                    'notify_failed' => 'not_goal_message_failed',
                    default => null,
                };
                $markWithoutNotification = in_array($candidate['decision'], [
                    'mark_success_without_notification',
                    'mark_failed_without_notification',
                ], true);

                if ($notificationDescription === null && ! $markWithoutNotification) {
                    return ['status' => 'skipped', 'notifications' => 0];
                }

                $notificationCount = $notificationDescription === null
                    ? 0
                    : $this->insertNotifications($connection, $goal, $candidate, $notificationDescription, $date);

                $connection->table('goals')->where('id', $goal->id)->where('notified', 0)->update(['notified' => 1]);

                return [
                    'status' => $notificationDescription === null ? 'marked_without_notification' : 'notified',
                    'notifications' => $notificationCount,
                ];
            }, 3);

            if ($result['status'] === 'notified') {
                $results['notified_goals']++;
            } elseif ($result['status'] === 'marked_without_notification') {
                $results['marked_without_notification']++;
            } else {
                $results['skipped']++;
            }
            $results['notifications'] += $result['notifications'];
        }

        return $results;
    }

    /**
     * @param  array{goal_id: int, goal_type: int, total: float|null, target: float, percent: float, decision: string}  $candidate
     */
    private function insertNotifications(
        Connection $connection,
        object $goal,
        array $candidate,
        string $description,
        CarbonImmutable $date,
    ): int {
        $staff = $connection->table('staff')
            ->where('active', 1)
            ->where('is_not_staff', 0)
            ->when((int) $goal->staff_id !== 0, fn ($query) => $query->where('staffid', (int) $goal->staff_id))
            ->orderBy('staffid')
            ->pluck('staffid');

        if ($staff->isEmpty()) {
            return 0;
        }

        $additionalData = serialize([
            $this->goalTypeLabel((int) $goal->goal_type),
            $goal->achievement,
            $candidate['total'],
            $this->formatDate((string) $goal->start_date, $connection),
            $this->formatDate((string) $goal->end_date, $connection),
        ]);
        $createdAt = CarbonImmutable::now($date->getTimezone())->format('Y-m-d H:i:s');
        $rows = $staff->map(static fn (int|string $staffId): array => [
            'isread' => 0,
            'isread_inline' => 0,
            'date' => $createdAt,
            'description' => $description,
            'fromuserid' => 0,
            'fromclientid' => 0,
            'from_fullname' => '',
            'touserid' => (int) $staffId,
            'fromcompany' => 1,
            'link' => null,
            'additional_data' => $additionalData,
        ])->all();

        $connection->table('notifications')->insert($rows);

        return $staff->count();
    }

    private function formatDate(string $date, Connection $connection): string
    {
        if ($date === '' || $date === '0000-00-00') {
            return '';
        }

        $configured = $connection->table('options')->where('name', 'dateformat')->value('value');
        $formats = explode('|', is_string($configured) ? $configured : '');
        $format = str_replace('%', '', $formats[1] ?? '');
        $format = $format !== '' ? $format : 'Y-m-d';
        $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $dateTime === false ? $date : $dateTime->format($format);
    }

    private function goalTypeLabel(int $goalType): string
    {
        return match ($goalType) {
            1 => 'Achieve Total Income',
            2 => 'Convert X Leads',
            3, 4 => 'Increase Customer Number',
            5, 7 => 'Make Contracts By Type',
            6 => 'X Estimates Conversion',
            8 => 'Invoiced Amount',
            default => '',
        };
    }
}
