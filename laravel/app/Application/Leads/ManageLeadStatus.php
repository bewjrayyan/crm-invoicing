<?php

namespace App\Application\Leads;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\LeadStatus;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageLeadStatus
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{MutationResult, LeadStatus}
     */
    public function handle(array $attributes, Staff $staff, ?LeadStatus $status = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $staff, $status): array {
            $isCreating = $status === null;
            $status ??= new LeadStatus;
            $values = ['name' => trim((string) $attributes['name'])];
            if ($isCreating) {
                $values['color'] = ($attributes['color'] ?? '') ?: '#757575';
                $values['statusorder'] = isset($attributes['statusorder']) && $attributes['statusorder'] !== null
                    ? (int) $attributes['statusorder']
                    : LeadStatus::query()->count() + 1;
                $values['isdefault'] = 0;
            } else {
                $values['color'] = ($attributes['color'] ?? '') ?: null;
                $values['statusorder'] = isset($attributes['statusorder']) && $attributes['statusorder'] !== null
                    ? (int) $attributes['statusorder'] : null;
            }
            $status->forceFill($values);
            if (! $status->isDirty()) {
                return [MutationResult::Unchanged, $status];
            }
            $status->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Leads Status Added [StatusID: {$status->getKey()}, Name: {$status->name}]"
                    : "Leads Status Updated [StatusID: {$status->getKey()}, Name: {$status->name}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $status];
        });
    }
}
