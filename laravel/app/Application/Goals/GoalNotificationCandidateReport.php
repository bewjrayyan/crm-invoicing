<?php

namespace App\Application\Goals;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GoalNotificationCandidateReport
{
    /**
     * @return list<array{goal_id: int, goal_type: int, total: float|null, target: float, percent: float, decision: string}>
     */
    public function forDate(CarbonImmutable $date): array
    {
        return DB::connection('legacy')
            ->table('goals')
            ->where('notified', 0)
            ->orderBy('id')
            ->get()
            ->map(fn (object $goal): array => $this->forGoal($goal, $date))
            ->all();
    }

    /**
     * @return array{goal_id: int, goal_type: int, total: float|null, target: float, percent: float, decision: string}
     */
    public function forGoal(object $goal, CarbonImmutable $date): array
    {
        $total = $this->totalFor($goal);
        $target = (float) $goal->achievement;

        if ($total === null) {
            return $this->candidate($goal, null, $target, 0.0, 'unsupported_goal_type');
        }

        if ($total >= $target) {
            $percent = 100.0;
        } elseif ($target === 0.0) {
            return $this->candidate($goal, $total, $target, 0.0, 'invalid_target');
        } else {
            $percent = $total === 0.0 ? 0.0 : (float) number_format(($total * 100) / $target, 2, '.', '');
        }

        $endDate = CarbonImmutable::parse((string) $goal->end_date, $date->getTimezone())->startOfDay();
        $today = $date->startOfDay();
        $decision = 'pending';

        if ($percent >= 100 && $today->greaterThanOrEqualTo($endDate)) {
            $decision = (int) $goal->notify_when_achieve === 1
                ? 'notify_success'
                : 'mark_success_without_notification';
        } elseif ($percent < 100 && $today->greaterThan($endDate)) {
            $decision = (int) $goal->notify_when_fail === 1
                ? 'notify_failed'
                : 'mark_failed_without_notification';
        }

        return $this->candidate($goal, $total, $target, $percent, $decision);
    }

    public function legacyToday(): CarbonImmutable
    {
        $timezone = DB::connection('legacy')
            ->table('options')
            ->where('name', 'default_timezone')
            ->value('value');
        $timezone = is_string($timezone) && $timezone !== '' ? $timezone : config('app.timezone');

        return CarbonImmutable::now($timezone)->startOfDay();
    }

    private function totalFor(object $goal): ?float
    {
        $database = DB::connection('legacy');
        $staffId = (int) $goal->staff_id;
        $startDate = (string) $goal->start_date;
        $endDate = (string) $goal->end_date;

        return match ((int) $goal->goal_type) {
            1 => $this->incomeTotal($database, $startDate, $endDate, $staffId),
            2 => $this->convertedLeadTotal($database, $startDate, $endDate, $staffId),
            3 => $this->newCustomerTotal($database, $startDate, $endDate, $staffId, true),
            4 => $this->newCustomerTotal($database, $startDate, $endDate, $staffId, false),
            5 => $this->contractTotal($database, $goal, $startDate, $endDate, $staffId, 'dateadded'),
            6 => $this->convertedEstimateTotal($database, $startDate, $endDate, $staffId),
            7 => $this->contractTotal($database, $goal, $startDate, $endDate, $staffId, 'datestart'),
            8 => $this->invoicedTotal($database, $startDate, $endDate, $staffId),
            default => null,
        };
    }

    private function incomeTotal(Connection $database, string $startDate, string $endDate, int $staffId): float
    {
        $query = $database->table('invoicepaymentrecords')
            ->whereBetween('invoicepaymentrecords.date', [$startDate, $endDate]);

        if ($staffId !== 0) {
            $query->join('invoices', 'invoices.id', '=', 'invoicepaymentrecords.invoiceid')
                ->where('invoices.sale_agent', $staffId);
        }

        return (float) ($query->sum('invoicepaymentrecords.amount') ?? 0);
    }

    private function convertedLeadTotal(Connection $database, string $startDate, string $endDate, int $staffId): float
    {
        $query = $database->table('leads')
            ->whereDate('date_converted', '>=', $startDate)
            ->whereDate('date_converted', '<=', $endDate)
            ->where('status', 1)
            ->whereExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('clients')
                    ->whereColumn('clients.leadid', 'leads.id');
            });

        if ($staffId !== 0) {
            $query->where(function (Builder $query) use ($staffId): void {
                $query->where(function (Builder $query) use ($staffId): void {
                    $query->where('assigned', 0)->where('addedfrom', $staffId);
                })->orWhere('assigned', $staffId);
            });
        }

        return (float) $query->count();
    }

    private function newCustomerTotal(Connection $database, string $startDate, string $endDate, int $staffId, bool $excludeLeads): float
    {
        $query = $database->table('clients')
            ->whereDate('datecreated', '>=', $startDate)
            ->whereDate('datecreated', '<=', $endDate);

        if ($excludeLeads) {
            $query->whereNull('leadid');
        }

        if ($staffId !== 0) {
            $query->where('addedfrom', $staffId);
        }

        return (float) $query->count();
    }

    private function contractTotal(Connection $database, object $goal, string $startDate, string $endDate, int $staffId, string $dateColumn): float
    {
        $query = $database->table('contracts')
            ->whereBetween($dateColumn, [$startDate, $endDate])
            ->where('contract_type', (int) $goal->contract_type)
            ->where('trash', 0);

        if ($staffId !== 0) {
            $query->where('addedfrom', $staffId);
        }

        return (float) $query->count();
    }

    private function convertedEstimateTotal(Connection $database, string $startDate, string $endDate, int $staffId): float
    {
        $cancelledInvoices = $database->table('invoices')
            ->select('id')
            ->where('status', 5);
        $query = $database->table('estimates')
            ->whereDate('invoiced_date', '>=', $startDate)
            ->whereDate('invoiced_date', '<=', $endDate)
            ->whereNotNull('invoiceid')
            ->whereNotIn('invoiceid', $cancelledInvoices);

        if ($staffId !== 0) {
            $query->where(function (Builder $query) use ($staffId): void {
                $query->where('addedfrom', $staffId)->orWhere('sale_agent', $staffId);
            });
        }

        return (float) $query->count();
    }

    private function invoicedTotal(Connection $database, string $startDate, string $endDate, int $staffId): float
    {
        $query = $database->table('invoices')
            ->whereBetween('date', [$startDate, $endDate]);

        if ($staffId !== 0) {
            $query->where('sale_agent', $staffId);
        }

        return (float) ($query->sum('total') ?? 0);
    }

    /**
     * @return array{goal_id: int, goal_type: int, total: float|null, target: float, percent: float, decision: string}
     */
    private function candidate(object $goal, ?float $total, float $target, float $percent, string $decision): array
    {
        return [
            'goal_id' => (int) $goal->id,
            'goal_type' => (int) $goal->goal_type,
            'total' => $total,
            'target' => $target,
            'percent' => $percent,
            'decision' => $decision,
        ];
    }
}
