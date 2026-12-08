<?php

namespace App\Application\Leads;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\LeadSource;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteLeadSource
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(LeadSource $source, Staff $staff): MutationResult
    {
        $database = DB::connection('legacy');
        if ($database->table('leads')->where('source', $source->getKey())->exists()
            || $database->table('leads_email_integration')->where('lead_source', $source->getKey())->exists()) {
            return MutationResult::Referenced;
        }
        $id = $source->getKey();
        $database->transaction(function () use ($source, $staff, $database, $id): void {
            $source->delete();
            $database->table('options')->where('name', 'leads_default_source')->where('value', (string) $id)->update(['value' => '']);
            $this->activityLogger->record("Leads Source Deleted [SourceID: {$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
