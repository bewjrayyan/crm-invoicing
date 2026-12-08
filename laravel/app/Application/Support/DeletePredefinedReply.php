<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\PredefinedReply;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeletePredefinedReply
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(PredefinedReply $reply, Staff $staff): MutationResult
    {
        $id = $reply->getKey();
        DB::connection('legacy')->transaction(function () use ($reply, $staff, $id): void {
            $reply->delete();
            $this->activityLogger->record("Predefined Reply Deleted [{$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
