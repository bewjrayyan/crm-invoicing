<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketPriority;
use Illuminate\Support\Facades\DB;

final class DeleteTicketPriority
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(TicketPriority $priority, Staff $staff): MutationResult
    {
        $connection = DB::connection('legacy');
        if ($connection->table('tickets')->where('priority', $priority->getKey())->exists()) {
            return MutationResult::Referenced;
        }

        $id = $priority->getKey();
        $connection->transaction(function () use ($priority, $staff, $id, $connection): void {
            $priority->delete();
            $connection->table('options')
                ->where('name', 'email_piping_default_priority')
                ->where('value', (string) $id)
                ->update(['value' => '']);
            $this->activityLogger->record("Ticket Priority Deleted [ID: {$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
