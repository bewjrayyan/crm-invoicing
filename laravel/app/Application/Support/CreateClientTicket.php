<?php

namespace App\Application\Support;

use App\Models\Contact;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateClientTicket
{
    public function __construct(
        private readonly PrivateAttachmentStorage $storage,
        private readonly TicketCustomFields $customFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function create(Contact $contact, array $data, array $files = []): int
    {
        $stored = [];
        try {
            return DB::connection('legacy')->transaction(function () use ($contact, $data, $files, &$stored): int {
                $database = DB::connection('legacy');
                $current = $database->table('contacts')->where('id', $contact->getKey())
                    ->where('userid', $contact->userid)->where('active', 1)->first();
                abort_unless($current !== null && $database->table('contact_permissions')
                    ->where('userid', $contact->getKey())->where('permission_id', 5)->exists(), 403);
                abort_unless($database->table('departments')->where('departmentid', $data['department'])
                    ->where('hidefromclient', 0)->exists(), 422);
                abort_unless($database->table('tickets_priorities')->where('priorityid', $data['priority'])->exists(), 422);
                abort_unless($database->table('tickets_status')->where('ticketstatusid', 1)->exists(), 422);

                $projectId = (int) ($data['project_id'] ?? 0);
                if ($projectId !== 0) {
                    abort_unless($database->table('contact_permissions')->where('userid', $contact->getKey())
                        ->where('permission_id', 6)->exists(), 403);
                    abort_unless($database->table('projects')->where('id', $projectId)
                        ->where('clientid', $contact->userid)->exists(), 422);
                }

                $serviceId = $data['service'] ?? null;
                if ($serviceId !== null) {
                    abort_unless($database->table('options')->where('name', 'services')->value('value') === '1'
                        && $database->table('services')->where('serviceid', $serviceId)->exists(), 422);
                }

                abort_unless(hash_equals($data['custom_field_fingerprint'],
                    $this->customFields->fingerprint($this->customFields->editable(lock: true))),
                    409, 'Ticket custom fields changed. Please reload the form.');

                $ticketId = $database->table('tickets')->insertGetId([
                    'userid' => $current->userid,
                    'contactid' => $current->id,
                    'email' => $current->email,
                    'name' => trim($current->firstname.' '.$current->lastname),
                    'department' => $data['department'],
                    'priority' => $data['priority'],
                    'service' => $serviceId,
                    'status' => 1,
                    'ticketkey' => bin2hex(random_bytes(16)),
                    'subject' => trim(strip_tags($data['subject'])),
                    'message' => nl2br(e(trim($data['message']))),
                    'date' => now()->toDateTimeString(),
                    'project_id' => $projectId,
                    'assigned' => 0,
                    'adminread' => 0,
                    'clientread' => 0,
                ]);
                $this->customFields->store($ticketId, $data['custom_field_values']);

                foreach ($files as $file) {
                    $attachment = $this->storage->store('tickets', $ticketId, $file);
                    $stored[] = $attachment;
                    $database->table('ticket_attachments')->insert([
                        'ticketid' => $ticketId,
                        'replyid' => null,
                        'file_name' => $attachment['file_name'],
                        'filetype' => substr((string) $file->getMimeType(), 0, 50),
                        'dateadded' => now()->toDateTimeString(),
                    ]);
                }

                $database->table('activity_log')->insert([
                    'description' => 'New Ticket Created [ID: '.$ticketId.']',
                    'staffid' => '',
                    'date' => now()->toDateTimeString(),
                ]);

                return $ticketId;
            }, $files === [] ? 3 : 1);
        } catch (Throwable $exception) {
            foreach ($stored as $attachment) {
                $this->storage->delete($attachment['path']);
            }

            throw $exception;
        }
    }
}
