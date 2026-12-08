<?php

namespace App\Application\Customers;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class SaveCustomerContact
{
    private const EMAIL_FLAGS = [
        'invoice_emails', 'estimate_emails', 'credit_note_emails', 'contract_emails',
        'task_emails', 'project_emails', 'ticket_emails',
    ];

    public function __construct(
        private LegacyActivityLogger $activity,
        private CustomerCustomFields $customFields,
        private TransferEmailTicketsToContact $ticketTransfer,
    ) {}

    /** @param array<string, mixed> $data
     * @param  Collection<int, object>  $fields
     * @param  array<int, string>  $fieldValues
     */
    public function handle(array $data, Customer $customer, Staff $staff, Collection $fields, array $fieldValues, ?Contact $contact = null): Contact
    {
        return DB::connection('legacy')->transaction(function () use ($data, $customer, $staff, $fields, $fieldValues, $contact): Contact {
            // Serialize primary-contact changes for this customer on MySQL/InnoDB.
            Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            $creating = $contact === null;
            if (! $creating) {
                $contact = Contact::query()->whereKey($contact->getKey())->where('userid', $customer->getKey())
                    ->lockForUpdate()->firstOrFail();
            } else {
                $contact = new Contact;
                $contact->userid = $customer->getKey();
                $contact->datecreated = now();
                $contact->email_verified_at = now();
            }

            foreach (['firstname', 'lastname', 'email', 'phonenumber', 'title', 'direction'] as $field) {
                $contact->{$field} = $field === 'email'
                    ? trim($data[$field]) : ($data[$field] ?? '');
            }
            if ($contact->direction === '') {
                $contact->direction = null;
            }
            if (! empty($data['password'])) {
                $contact->password = Hash::make($data['password']);
                $contact->last_password_change = now();
            }
            $contact->active = (bool) ($data['active'] ?? false);
            foreach (self::EMAIL_FLAGS as $flag) {
                $contact->{$flag} = (bool) ($data[$flag] ?? false);
            }

            $otherPrimary = Contact::query()->where('userid', $customer->getKey())
                ->when(! $creating, fn ($query) => $query->where('id', '!=', $contact->getKey()))
                ->where('is_primary', true)->exists();
            $requestedPrimary = (bool) ($data['is_primary'] ?? false);
            $contact->is_primary = $requestedPrimary || ! $otherPrimary;

            if ($contact->is_primary) {
                Contact::query()->where('userid', $customer->getKey())
                    ->when(! $creating, fn ($query) => $query->where('id', '!=', $contact->getKey()))
                    ->where('is_primary', true)->update(['is_primary' => false]);
            }
            $changed = $contact->isDirty();
            $contact->save();

            if ($creating) {
                $this->ticketTransfer->handle($contact);
            }

            $permissions = array_map('intval', $data['permissions'] ?? []);
            $existing = DB::connection('legacy')->table('contact_permissions')
                ->where('userid', $contact->getKey())->pluck('permission_id')->map(fn ($id) => (int) $id)->all();
            $remove = array_diff($existing, $permissions);
            $add = array_diff($permissions, $existing);
            if ($remove !== []) {
                DB::connection('legacy')->table('contact_permissions')->where('userid', $contact->getKey())
                    ->whereIn('permission_id', $remove)->delete();
            }
            foreach ($add as $id) {
                DB::connection('legacy')->table('contact_permissions')->insert([
                    'userid' => $contact->getKey(), 'permission_id' => $id,
                ]);
            }

            $customFieldsChanged = $this->customFields->saveForContact((int) $contact->getKey(), $staff, $fields, $fieldValues);

            if ($creating || $changed || $add !== [] || $remove !== [] || $customFieldsChanged) {
                $this->activity->record('Contact '.($creating ? 'Created' : 'Updated').' [ID: '.$contact->getKey().']', $staff);
            }

            return $contact;
        });
    }
}
