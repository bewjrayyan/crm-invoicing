<?php

namespace App\Console\Commands;

use App\Application\Goals\GoalNotificationCandidateReport;
use App\Application\Goals\GoalNotificationDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('migration:goals-notify {--date= : Evaluate legacy date rules for a specific YYYY-MM-DD date} {--apply : Deliver notifications and mark completed goals}')]
#[Description('Preview or deliver legacy-compatible goal notifications')]
class GoalsNotificationDeliveryCommand extends Command
{
    public function handle(GoalNotificationCandidateReport $report, GoalNotificationDelivery $delivery): int
    {
        $dateOption = $this->option('date');
        if ($dateOption !== null && (
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateOption) !== 1
            || ! checkdate((int) substr($dateOption, 5, 2), (int) substr($dateOption, 8, 2), (int) substr($dateOption, 0, 4))
        )) {
            $this->components->error('The date must be a valid YYYY-MM-DD value.');

            return self::FAILURE;
        }

        if ($this->option('apply') && $dateOption !== null) {
            $this->components->error('Applying notifications always evaluates the current legacy date; --date is available for dry runs only.');

            return self::FAILURE;
        }

        $legacyToday = $report->legacyToday();
        $date = $dateOption === null
            ? $legacyToday
            : CarbonImmutable::parse($dateOption, $legacyToday->getTimezone());

        if (! $this->option('apply')) {
            $candidates = $report->forDate($date);
            $this->table(
                ['Goal ID', 'Legacy decision'],
                array_map(static fn (array $candidate): array => [$candidate['goal_id'], $candidate['decision']], $candidates),
            );
            $this->components->info('Dry run: no notifications were sent and no goal rows were changed.');

            return self::SUCCESS;
        }

        if (! config('legacy.goals.notification_delivery_enabled')
            || ! config('legacy.database.writes_enabled')
            || config('legacy.database.read_only')) {
            $this->components->error('Delivery requires GOALS_NOTIFICATION_DELIVERY_ENABLED=true, LEGACY_WRITES_ENABLED=true and LEGACY_DB_READ_ONLY=false.');

            return self::FAILURE;
        }

        $owner = DB::connection('legacy')->table('options')
            ->where('name', 'goals_notification_owner')
            ->value('value');
        if ($owner !== 'laravel') {
            $this->components->error('CodeIgniter still owns goal notifications. Set goals_notification_owner=laravel on the clone before enabling delivery.');

            return self::FAILURE;
        }

        $results = $delivery->deliver($date);
        $this->components->info(sprintf(
            'Created %d notifications for %d goals; marked %d goals without notifications; skipped %d.',
            $results['notifications'],
            $results['notified_goals'],
            $results['marked_without_notification'],
            $results['skipped'],
        ));
        if ($results['notifications'] > 0) {
            $this->components->warn('Notification hooks and realtime Pusher delivery are not migrated; rows are available in the Laravel inbox.');
        }

        return self::SUCCESS;
    }
}
