<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketService;
use Illuminate\Support\Facades\DB;

final class DeleteTicketService
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(TicketService $service, Staff $staff): MutationResult
    {
        if (DB::connection('legacy')->table('tickets')->where('service', $service->getKey())->exists()) {
            return MutationResult::Referenced;
        }

        $id = $service->getKey();
        DB::connection('legacy')->transaction(function () use ($service, $staff, $id): void {
            $service->delete();
            $this->activityLogger->record("Ticket Service Deleted [ID: {$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
