<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketService;
use Illuminate\Support\Facades\DB;

final class ManageTicketService
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /** @return array{MutationResult, TicketService} */
    public function handle(string $name, Staff $staff, ?TicketService $service = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($name, $staff, $service): array {
            $isCreating = $service === null;
            $service ??= new TicketService;
            $service->forceFill(['name' => trim($name)]);
            if (! $service->isDirty()) {
                return [MutationResult::Unchanged, $service];
            }
            $service->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Ticket Service Added [ID: {$service->getKey()}.{$service->name}]"
                    : "Ticket Service Updated [ID: {$service->getKey()} Name: {$service->name}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $service];
        });
    }
}
