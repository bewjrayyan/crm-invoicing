<?php

namespace App\Application\Leads;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteLeadStatus
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(LeadStatus $status, Staff $staff): MutationResult
    {
        $database = DB::connection('legacy');
        if ($database->table('leads')->where('status', $status->getKey())->exists()
            || $database->table('leads_email_integration')->where('lead_status', $status->getKey())->exists()) {
            return MutationResult::Referenced;
        }
        $id = $status->getKey();
        $database->transaction(function () use ($status, $staff, $database, $id): void {
            $status->delete();
            $database->table('options')->where('name', 'leads_default_status')->where('value', (string) $id)->update(['value' => '']);
            $this->activityLogger->record("Leads Status Deleted [StatusID: {$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
