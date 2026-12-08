<?php

namespace App\Application\Leads;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\LeadSource;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageLeadSource
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /** @return array{MutationResult, LeadSource} */
    public function handle(string $name, Staff $staff, ?LeadSource $source = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($name, $staff, $source): array {
            $isCreating = $source === null;
            $source ??= new LeadSource;
            $source->forceFill(['name' => trim($name)]);
            if (! $source->isDirty()) {
                return [MutationResult::Unchanged, $source];
            }
            $source->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Leads Source Added [SourceID: {$source->getKey()}, Name: {$source->name}]"
                    : "Leads Source Updated [SourceID: {$source->getKey()}, Name: {$source->name}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $source];
        });
    }
}
