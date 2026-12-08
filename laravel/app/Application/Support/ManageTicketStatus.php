<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketStatus;
use Illuminate\Support\Facades\DB;

final class ManageTicketStatus
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, Staff $staff, ?TicketStatus $status = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $staff, $status): MutationResult {
            $isCreating = $status === null;
            $status ??= new TicketStatus;
            $status->forceFill([
                'name' => trim((string) $attributes['name']),
                'statuscolor' => ($attributes['statuscolor'] ?? '') ?: null,
                'statusorder' => isset($attributes['statusorder']) && $attributes['statusorder'] !== ''
                    ? (int) $attributes['statusorder']
                    : null,
            ]);
            if ($isCreating) {
                $status->isdefault = 0;
            }
            if (! $status->isDirty()) {
                return MutationResult::Unchanged;
            }
            $status->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Ticket Status Added [ID: {$status->getKey()}, {$status->name}]"
                    : "Ticket Status Updated [ID: {$status->getKey()} Name: {$status->name}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }
}
