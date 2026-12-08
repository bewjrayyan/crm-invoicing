<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Staff;
use App\Models\TicketPriority;
use Illuminate\Support\Facades\DB;

final class ManageTicketPriority
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(string $name, Staff $staff, ?TicketPriority $priority = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($name, $staff, $priority): MutationResult {
            $isCreating = $priority === null;
            $priority ??= new TicketPriority;
            $priority->forceFill(['name' => trim($name)]);
            if (! $priority->isDirty()) {
                return MutationResult::Unchanged;
            }
            $priority->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Ticket Priority Added [ID: {$priority->getKey()}, Name: {$priority->name}]"
                    : "Ticket Priority Updated [ID: {$priority->getKey()} Name: {$priority->name}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }
}
