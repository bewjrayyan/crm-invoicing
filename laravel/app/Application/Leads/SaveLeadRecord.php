<?php

namespace App\Application\Leads;

use App\Application\Customers\CustomerCustomFields;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveLeadRecord
{
    public function __construct(
        private LegacyClock $clock,
        private LegacyActivityLogger $activity,
        private CustomerCustomFields $customFields,
    ) {}

    /** @param array<string, mixed> $data
     * @param  Collection<int, object>  $fields
     * @param  array<int, string>  $fieldValues
     */
    public function handle(array $data, Staff $staff, Collection $fields, array $fieldValues, ?Lead $lead = null): Lead
    {
        $tags = $this->parseTags($data['tags'] ?? '');

        return DB::connection('legacy')->transaction(function () use ($data, $staff, $fields, $fieldValues, $lead, $tags): Lead {
            $creating = $lead === null;
            $lead = $creating ? new Lead : Lead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();
            if (! $creating) {
                abort_unless($staff->canPerform('view', 'leads')
                    || (int) $lead->assigned === (int) $staff->getKey()
                    || (int) $lead->addedfrom === (int) $staff->getKey()
                    || $lead->is_public, 403);
            }
            $assigned = (int) ($data['assigned'] ?? 0);
            $oldAssigned = $creating ? 0 : (int) $lead->assigned;
            abort_unless(DB::connection('legacy')->table('leads_status')->where('id', $data['status'])->exists()
                && DB::connection('legacy')->table('leads_sources')->where('id', $data['source'])->exists(),
                409, 'Lead status or source changed. Reload and try again.');
            if ($assigned !== 0) {
                abort_unless(Staff::query()->whereKey($assigned)->where('active', 1)
                    ->where('is_not_staff', 0)->exists(), 409, 'Assigned staff is no longer active.');
            }
            if ($assigned !== $oldAssigned && $assigned !== 0 && $assigned !== (int) $staff->getKey()
                && ! ($data['notification_gap_acknowledged'] ?? false)) {
                throw ValidationException::withMessages([
                    'notification_gap_acknowledged' => 'Acknowledge that assignment email and realtime notifications are not sent by Laravel yet.',
                ]);
            }

            $now = $this->clock->now();
            $oldStatus = $creating ? null : (int) $lead->status;
            $attributes = [
                'name' => trim($data['name']),
                'title' => $this->optional($data, 'title'),
                'company' => $this->optional($data, 'company'),
                'email' => $this->optional($data, 'email'),
                'phonenumber' => $this->optional($data, 'phonenumber'),
                'website' => $this->optional($data, 'website'),
                'description' => $this->safeMultiline($data['description'] ?? null),
                'address' => $this->optionalPlainText($data, 'address'),
                'city' => $this->optional($data, 'city'),
                'state' => $this->optional($data, 'state'),
                'zip' => $this->optional($data, 'zip'),
                'country' => (int) ($data['country'] ?? 0),
                'lead_value' => $data['lead_value'] ?? null,
                'status' => (int) $data['status'],
                'source' => (int) $data['source'],
                'assigned' => $assigned,
                'is_public' => (bool) ($data['is_public'] ?? false),
            ];
            if ($creating) {
                $attributes += [
                    'hash' => bin2hex(random_bytes(16)),
                    'dateadded' => $now->toDateTimeString(),
                    'addedfrom' => $staff->getKey(),
                    'dateassigned' => $assigned ? $now->toDateString() : null,
                ];
            } elseif ($assigned !== $oldAssigned) {
                $attributes['dateassigned'] = $assigned ? $now->toDateString() : null;
            }
            if (! $creating && $oldStatus !== (int) $data['status']) {
                $attributes['last_status_change'] = $now->toDateTimeString();
                $attributes['lost'] = 0;
                $attributes['junk'] = 0;
            }

            $lead->forceFill($attributes);
            $changed = $lead->isDirty();
            $lead->save();
            $this->customFields->saveForLead((int) $lead->getKey(), $staff, $fields, $fieldValues);
            $this->syncTags((int) $lead->getKey(), $tags);
            if ($creating || $changed) {
                $this->activity->record(($creating ? 'New Lead Added' : 'Lead Updated').' [ID: '.$lead->getKey().']', $staff);
            }
            if ($creating) {
                $this->logLeadActivity($lead, $staff, 'not_lead_activity_created', $now->toDateTimeString());
            } elseif ($oldStatus !== (int) $lead->status) {
                $oldStatusName = DB::connection('legacy')->table('leads_status')->where('id', $oldStatus)->value('name') ?? '';
                $newStatusName = DB::connection('legacy')->table('leads_status')->where('id', $lead->status)->value('name') ?? '';
                $this->logLeadActivity($lead, $staff, 'not_lead_activity_status_updated', $now->toDateTimeString(),
                    serialize([trim($staff->firstname.' '.$staff->lastname), $oldStatusName, $newStatusName]));
            }
            if ($assigned !== $oldAssigned && $assigned !== 0) {
                $assignee = Staff::query()->whereKey($assigned)->first(['staffid', 'firstname', 'lastname']);
                $this->logLeadActivity($lead, $staff, 'not_lead_activity_assigned_to', $now->toDateTimeString(),
                    serialize([trim($staff->firstname.' '.$staff->lastname), $assignee ? trim($assignee->firstname.' '.$assignee->lastname) : '']));
            }

            return $lead;
        });
    }

    /** @return list<string> */
    private function parseTags(string $input): array
    {
        $tags = [];
        foreach (explode(',', $input) as $part) {
            $name = str_replace('"', "'", trim($part));
            if ($name === '') {
                continue;
            }
            if (in_array($name, $tags, true)) {
                continue;
            }
            if (mb_strlen($name) > 100 || count($tags) >= 20 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                throw ValidationException::withMessages(['tags' => 'Use at most 20 tags, each up to 100 characters.']);
            }
            $tags[] = $name;
        }

        return $tags;
    }

    /** @param list<string> $tags */
    private function syncTags(int $leadId, array $tags): void
    {
        $existing = DB::connection('legacy')->table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.rel_type', 'lead')->where('taggables.rel_id', $leadId)
            ->orderBy('taggables.tag_order')->pluck('tags.name')->all();
        if ($existing === $tags) {
            return;
        }

        DB::connection('legacy')->table('taggables')->where('rel_type', 'lead')->where('rel_id', $leadId)->delete();
        foreach ($tags as $position => $name) {
            $tagId = DB::connection('legacy')->table('tags')->where('name', $name)->orderBy('id')->value('id');
            if ($tagId === null) {
                $tagId = DB::connection('legacy')->table('tags')->insertGetId(['name' => $name]);
            }
            DB::connection('legacy')->table('taggables')->insert([
                'tag_id' => $tagId, 'rel_id' => $leadId, 'rel_type' => 'lead', 'tag_order' => $position + 1,
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function optional(array $data, string $key): ?string
    {
        $value = trim((string) ($data[$key] ?? ''));

        return $value === '' ? null : $value;
    }

    /** @param array<string, mixed> $data */
    private function optionalPlainText(array $data, string $key): ?string
    {
        $value = trim(strip_tags((string) ($data[$key] ?? '')));

        return $value === '' ? null : $value;
    }

    private function safeMultiline(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : nl2br(e($value));
    }

    private function logLeadActivity(Lead $lead, Staff $staff, string $description, string $date, ?string $additionalData = null): void
    {
        DB::connection('legacy')->table('lead_activity_log')->insert([
            'leadid' => $lead->getKey(),
            'description' => $description,
            'additional_data' => $additionalData,
            'date' => $date,
            'staffid' => $staff->getKey(),
            'full_name' => trim($staff->firstname.' '.$staff->lastname),
            'custom_activity' => 0,
        ]);
    }
}
