<?php

namespace App\Application\ReferenceData;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\ContractType;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DeleteContractType
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(ContractType $contractType, Staff $staff): MutationResult
    {
        if (Schema::connection('legacy')->hasTable('contracts')
            && DB::connection('legacy')->table('contracts')
                ->where('contract_type', $contractType->getKey())
                ->exists()) {
            return MutationResult::Referenced;
        }

        $contractTypeId = $contractType->getKey();

        DB::connection('legacy')->transaction(function () use ($contractType, $contractTypeId, $staff): void {
            $contractType->delete();
            $this->activityLogger->record("Contract Deleted [{$contractTypeId}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
