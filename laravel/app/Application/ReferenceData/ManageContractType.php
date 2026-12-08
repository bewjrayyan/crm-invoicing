<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\ContractType;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageContractType
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(string $name, Staff $staff, ?ContractType $contractType = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($contractType, $name, $staff): MutationResult {
            $isCreating = $contractType === null;
            $contractType ??= new ContractType;
            $contractType->forceFill(['name' => trim($name)]);

            if (! $contractType->isDirty()) {
                return MutationResult::Unchanged;
            }

            $contractType->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Contract Type Added [{$contractType->name}]"
                    : "Contract Type Updated [{$contractType->name}, ID:{$contractType->getKey()}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }
}
