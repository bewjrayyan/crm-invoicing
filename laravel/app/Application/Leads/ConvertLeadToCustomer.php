<?php

namespace App\Application\Leads;

use App\Application\Customers\TransferEmailTicketsToContact;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConvertLeadToCustomer
{
    private const CUSTOMER_COLUMNS = [
        'company' => 100, 'vat' => 50, 'phonenumber' => 30, 'website' => 150,
        'address' => 191, 'city' => 100, 'state' => 50, 'zip' => 15,
    ];

    private const CONTACT_COLUMNS = [
        'firstname' => 300, 'lastname' => 300, 'phonenumber' => 100, 'title' => 200,
    ];

    public function __construct(
        private LegacyActivityLogger $activity,
        private LegacyClock $clock,
        private TransferEmailTicketsToContact $ticketTransfer,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(Lead $lead, Staff $staff, array $data): Customer
    {
        return DB::connection('legacy')->transaction(function () use ($lead, $staff, $data): Customer {
            $lead = Lead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();
            if (! $staff->canPerform('create', 'customers') || $staff->is_not_staff
                || ! ($staff->canPerform('view', 'leads') || (int) $lead->assigned === (int) $staff->getKey()
                    || (int) $lead->addedfrom === (int) $staff->getKey() || $lead->is_public)) {
                abort(403);
            }
            if ($lead->date_converted || (int) $lead->client_id > 0
                || Customer::query()->where('leadid', $lead->getKey())->exists()) {
                throw ValidationException::withMessages(['lead' => 'This lead has already been converted.']);
            }
            $fieldRows = DB::connection('legacy')->table('customfieldsvalues as values')
                ->leftJoin('customfields as fields', 'fields.id', '=', 'values.fieldid')
                ->where('values.relid', $lead->getKey())->where('values.fieldto', 'leads')
                ->whereNotNull('values.value')->where('values.value', '!=', '')
                ->orderBy('values.id')->get(['values.fieldid', 'values.value', 'fields.id as definition_id',
                    'fields.name', 'fields.fieldto as definition_fieldto', 'fields.type', 'fields.active', 'fields.only_admin',
                    'fields.required', 'fields.options', 'fields.display_inline', 'fields.field_order',
                    'fields.show_on_table', 'fields.show_on_pdf', 'fields.show_on_ticket_form',
                    'fields.show_on_client_portal', 'fields.disalow_client_to_edit',
                    'fields.default_value', 'fields.bs_column']);
            $fieldMapping = $this->prepareFieldMapping($fieldRows->all(), $data['field_mapping'] ?? [], $staff);
            if (DB::connection('legacy')->table('options')->where('name', 'gdpr_after_lead_converted_delete')->value('value') === '1') {
                throw ValidationException::withMessages(['lead' => 'GDPR delete-after-conversion is not supported by this Laravel action.']);
            }
            if (Contact::query()->where('email', trim($data['email']))->exists()) {
                throw ValidationException::withMessages(['email' => 'A contact already uses this email address.']);
            }
            $status = DB::connection('legacy')->table('leads_status')->where('isdefault', 1)->value('id');
            if (! $status) {
                throw ValidationException::withMessages(['lead' => 'A default converted-lead status is required.']);
            }
            $autoAssign = DB::connection('legacy')->table('options')
                ->where('name', 'auto_assign_customer_admin_after_lead_convert')->value('value') === '1';
            if (! $staff->canPerform('view', 'customers') && ! $autoAssign) {
                throw ValidationException::withMessages(['lead' => 'Customer assignment must be enabled before this staff member can convert leads.']);
            }

            $now = $this->clock->now()->toDateTimeString();
            $address = trim((string) ($data['address'] ?? ''));
            $customer = new Customer;
            $customer->forceFill([
                'company' => trim($data['company']),
                'phonenumber' => $data['phonenumber'] ?? null,
                'website' => $data['website'] ?? null,
                'address' => $address ?: null,
                'city' => $data['city'] ?? null,
                'state' => $data['state'] ?? null,
                'zip' => $data['zip'] ?? null,
                'country' => $data['country'],
                'billing_street' => $address ?: null,
                'billing_city' => $data['city'] ?? null,
                'billing_state' => $data['state'] ?? null,
                'billing_zip' => $data['zip'] ?? null,
                'billing_country' => $data['country'],
                'default_language' => $lead->default_language,
                'leadid' => $lead->getKey(),
                'datecreated' => $now,
                'addedfrom' => $staff->getKey(),
            ])->save();

            $contact = new Contact;
            $contact->forceFill([
                'userid' => $customer->getKey(),
                'is_primary' => 1,
                'firstname' => trim($data['firstname']),
                'lastname' => trim($data['lastname']),
                'email' => trim($data['email']),
                'phonenumber' => $data['phonenumber'] ?? '',
                'title' => $data['title'] ?? '',
                'password' => Hash::make($data['password']),
                'datecreated' => $now,
                'email_verified_at' => $now,
                'last_password_change' => $now,
                'active' => 1,
            ])->save();

            foreach ($fieldMapping as [$field, $mode, $target, $value]) {
                if ($mode === 'skip') {
                    continue;
                }
                if ($mode === 'customer_custom' || $mode === 'contact_custom') {
                    $fieldTo = $mode === 'customer_custom' ? 'customers' : 'contacts';
                    $relId = $mode === 'customer_custom' ? $customer->getKey() : $contact->getKey();
                    $targetField = DB::connection('legacy')->table('customfields')
                        ->where('fieldto', $fieldTo)->where('name', $field->name)->first();
                    if ($targetField) {
                        if (! $targetField->active || $targetField->type !== $field->type
                            || (! $staff->isAdministrator() && $targetField->only_admin)) {
                            throw ValidationException::withMessages(['field_mapping' => 'A matching destination custom field is incompatible or unavailable.']);
                        }
                        $fieldId = $targetField->id;
                    } else {
                        $slug = Str::slug($fieldTo.' '.$field->name, '_');
                        $fieldId = DB::connection('legacy')->table('customfields')->insertGetId([
                            'fieldto' => $fieldTo, 'name' => $field->name,
                            'slug' => substr($slug !== '' ? $slug : $fieldTo.'_field_'.$field->fieldid, 0, 150),
                            'required' => $field->required, 'type' => $field->type,
                            'options' => $field->options, 'display_inline' => $field->display_inline,
                            'field_order' => $field->field_order, 'active' => $field->active,
                            'only_admin' => $field->only_admin, 'show_on_table' => $field->show_on_table,
                            'bs_column' => $field->bs_column, 'show_on_pdf' => $field->show_on_pdf,
                            'show_on_ticket_form' => $field->show_on_ticket_form,
                            'show_on_client_portal' => $field->show_on_client_portal,
                            'disalow_client_to_edit' => $field->disalow_client_to_edit,
                            'default_value' => $field->default_value,
                        ]);
                    }
                    DB::connection('legacy')->table('customfieldsvalues')->insert([
                        'relid' => $relId, 'fieldid' => $fieldId, 'fieldto' => $fieldTo, 'value' => $value,
                    ]);
                } elseif ($mode === 'customer_column') {
                    $customer->forceFill([$target => $value])->save();
                } else {
                    $contact->forceFill([$target => $value])->save();
                }
            }

            $permissions = @unserialize((string) DB::connection('legacy')->table('options')
                ->where('name', 'default_contact_permissions')->value('value'), ['allowed_classes' => false]);
            $permissions = array_values(array_unique(array_map('intval', array_filter(
                is_array($permissions) ? $permissions : [], fn (mixed $permission): bool => is_scalar($permission) && is_numeric($permission)
            ))));
            foreach ($permissions as $permission) {
                if (! in_array($permission, [1, 2, 3, 4, 5, 6], true)) {
                    continue;
                }
                DB::connection('legacy')->table('contact_permissions')->insert([
                    'userid' => $contact->getKey(), 'permission_id' => $permission,
                ]);
            }
            $contact->forceFill([
                'invoice_emails' => in_array(1, $permissions ?: [], true),
                'credit_note_emails' => in_array(1, $permissions ?: [], true),
                'estimate_emails' => in_array(2, $permissions ?: [], true),
                'contract_emails' => in_array(3, $permissions ?: [], true),
                'ticket_emails' => in_array(5, $permissions ?: [], true),
                'project_emails' => in_array(6, $permissions ?: [], true),
                'task_emails' => in_array(6, $permissions ?: [], true),
            ])->save();

            $this->ticketTransfer->handle($contact);

            if ($data['transfer_notes'] ?? false) {
                DB::connection('legacy')->table('notes')->where('rel_type', 'lead')->where('rel_id', $lead->getKey())
                    ->orderBy('id')->chunkById(100, function ($notes) use ($customer): void {
                        foreach ($notes as $note) {
                            DB::connection('legacy')->table('notes')->insert([
                                'rel_id' => $customer->getKey(), 'rel_type' => 'customer',
                                'dateadded' => $note->dateadded, 'addedfrom' => $note->addedfrom,
                                'description' => $note->description, 'date_contacted' => $note->date_contacted,
                            ]);
                        }
                    });
            }
            if ($data['transfer_consent'] ?? false) {
                DB::connection('legacy')->table('consents')->where('lead_id', $lead->getKey())
                    ->orderBy('id')->chunkById(100, function ($consents) use ($contact): void {
                        foreach ($consents as $consent) {
                            $copy = (array) $consent;
                            unset($copy['id']);
                            $copy['lead_id'] = 0;
                            $copy['contact_id'] = $contact->getKey();
                            DB::connection('legacy')->table('consents')->insert($copy);
                        }
                    });
            }
            if (! $staff->canPerform('view', 'customers') && $autoAssign) {
                DB::connection('legacy')->table('customer_admins')->insert([
                    'customer_id' => $customer->getKey(), 'staff_id' => $staff->getKey(), 'date_assigned' => $now,
                ]);
            }

            DB::connection('legacy')->table('lead_activity_log')->insert([
                'leadid' => $lead->getKey(), 'description' => 'not_lead_activity_converted',
                'additional_data' => serialize([trim($staff->firstname.' '.$staff->lastname)]),
                'date' => $now, 'staffid' => $staff->getKey(),
                'full_name' => trim($staff->firstname.' '.$staff->lastname),
            ]);
            $lead->forceFill([
                'date_converted' => $now, 'status' => $status, 'client_id' => $customer->getKey(),
                'junk' => 0, 'lost' => 0,
            ])->save();
            $this->activity->record('New Client Created [ID: '.$customer->getKey().', From Staff: '.$staff->getKey().']', $staff);
            $this->activity->record('Contact Created [ID: '.$contact->getKey().']', $staff);
            $this->activity->record('Created Lead Client Profile [LeadID: '.$lead->getKey().', ClientID: '.$customer->getKey().']', $staff);

            return $customer;
        });
    }

    /** @param array<int, object> $rows
     * @param  array<int|string, mixed>  $mapping
     * @return array<int, array{object, string, ?string, string}>
     */
    private function prepareFieldMapping(array $rows, array $mapping, Staff $staff): array
    {
        $ids = array_map(fn (object $row): int => (int) $row->fieldid, $rows);
        if (count($ids) !== count(array_unique($ids))
            || array_diff(array_map('strval', array_keys($mapping)), array_map('strval', $ids)) !== []
            || count($mapping) !== count($ids)) {
            throw ValidationException::withMessages(['field_mapping' => 'Provide one mapping for every populated lead custom field.']);
        }
        $usedColumns = [];
        $usedCustomFields = [];
        $prepared = [];
        foreach ($rows as $row) {
            if ($row->definition_id === null || $row->definition_fieldto !== 'leads' || ! $row->active
                || (! $staff->isAdministrator() && $row->only_admin)) {
                throw ValidationException::withMessages(['field_mapping' => 'A lead custom field is missing, inactive or unavailable to this staff member.']);
            }
            $choice = $mapping[$row->fieldid] ?? null;
            if (! is_array($choice)) {
                throw ValidationException::withMessages(['field_mapping' => 'A lead custom field mapping is missing.']);
            }
            $mode = $choice['mode'] ?? '';
            $target = null;
            $value = (string) $row->value;
            if ($mode === 'customer_column' || $mode === 'contact_column') {
                $target = $choice[$mode] ?? null;
                $allowed = $mode === 'customer_column' ? self::CUSTOMER_COLUMNS : self::CONTACT_COLUMNS;
                if (! is_string($target) || ! isset($allowed[$target])
                    || preg_match('/<[^>]*>/', $value) || mb_strlen(trim($value)) > $allowed[$target]
                    || (in_array($target, ['company', 'firstname', 'lastname'], true) && trim($value) === '')
                    || ($target === 'website' && (! filter_var($value, FILTER_VALIDATE_URL)
                        || ! in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)))) {
                    throw ValidationException::withMessages(['field_mapping' => 'The selected destination column or custom-field value is invalid.']);
                }
                $columnKey = $mode.':'.$target;
                if (isset($usedColumns[$columnKey])) {
                    throw ValidationException::withMessages(['field_mapping' => 'Only one lead field may overwrite each destination column.']);
                }
                $usedColumns[$columnKey] = true;
                $value = trim($value);
            } elseif (! in_array($mode, ['customer_custom', 'contact_custom', 'skip'], true)) {
                throw ValidationException::withMessages(['field_mapping' => 'Invalid lead custom field mapping.']);
            } elseif ($mode !== 'skip') {
                $customKey = $mode.':'.mb_strtolower($row->name);
                if (isset($usedCustomFields[$customKey])) {
                    throw ValidationException::withMessages(['field_mapping' => 'Two lead fields cannot write the same destination custom field.']);
                }
                $usedCustomFields[$customKey] = true;
            }
            $prepared[] = [$row, $mode, $target, $value];
        }

        return $prepared;
    }
}
