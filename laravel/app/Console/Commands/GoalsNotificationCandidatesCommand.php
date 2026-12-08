<?php

namespace App\Console\Commands;

use App\Application\Goals\GoalNotificationCandidateReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('migration:goals-notification-candidates {--date= : Evaluate legacy date rules for a specific YYYY-MM-DD date}')]
#[Description('Report legacy goal notification candidates without sending or marking them')]
class GoalsNotificationCandidatesCommand extends Command
{
    public function handle(GoalNotificationCandidateReport $report): int
    {
        $dateOption = $this->option('date');

        if ($dateOption !== null && (
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateOption) !== 1
            || ! checkdate((int) substr($dateOption, 5, 2), (int) substr($dateOption, 8, 2), (int) substr($dateOption, 0, 4))
        )) {
            $this->components->error('The date must be a valid YYYY-MM-DD value.');

            return self::FAILURE;
        }

        $date = $dateOption === null
            ? $report->legacyToday()
            : CarbonImmutable::parse($dateOption);
        $candidates = $report->forDate($date);

        $this->table(
            ['Goal ID', 'Type', 'Total', 'Target', 'Percent', 'Legacy decision'],
            array_map(
                static fn (array $candidate): array => [
                    $candidate['goal_id'],
                    $candidate['goal_type'],
                    $candidate['total'] === null ? 'n/a' : number_format($candidate['total'], 2, '.', ''),
                    number_format($candidate['target'], 2, '.', ''),
                    number_format($candidate['percent'], 2, '.', ''),
                    $candidate['decision'],
                ],
                $candidates,
            ),
        );
        $this->components->info('Read-only report: no notifications were sent and no goal rows were changed.');

        return self::SUCCESS;
    }
}
