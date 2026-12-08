<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketStatus;
use Illuminate\Support\Facades\DB;

final class DeleteTicketStatus
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(TicketStatus $status, Staff $staff): MutationResult
    {
        if ($status->isdefault) {
            return MutationResult::DefaultProtected;
        }
        if (DB::connection('legacy')->table('tickets')->where('status', $status->getKey())->exists()) {
            return MutationResult::Referenced;
        }

        $id = $status->getKey();
        DB::connection('legacy')->transaction(function () use ($status, $staff, $id): void {
            $status->delete();
            $this->activityLogger->record("Ticket Status Deleted [ID: {$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
