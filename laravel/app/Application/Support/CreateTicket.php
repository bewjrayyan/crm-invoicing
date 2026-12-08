<?php

namespace App\Application\Support;

use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateTicket
{
    public function __construct(
        private readonly LegacyHtmlPurifier $purifier,
        private readonly PrivateAttachmentStorage $storage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function create(array $data, Staff $staff, array $files = []): int
    {
        $stored = [];
        try {
            return DB::connection('legacy')->transaction(function () use ($data, $staff, $files, &$stored): int {
                $database = DB::connection('legacy');
                $departmentId = (int) $data['department'];
                abort_unless($database->table('departments')->where('departmentid', $departmentId)->exists(), 422);
                if (! $staff->isAdministrator()
                    && $database->table('options')->where('name', 'staff_access_only_assigned_departments')->value('value') === '1') {
                    abort_unless($database->table('staff_departments')->where('staffid', $staff->getKey())
                        ->where('departmentid', $departmentId)->exists(), 403);
                }

                $contact = isset($data['contact_id']) ? $database->table('contacts')
                    ->where('id', $data['contact_id'])->where('active', 1)->first() : null;
                if (isset($data['contact_id'])) {
                    abort_unless($contact !== null, 422);
                }
                $assigned = (int) ($data['assigned'] ?? 0);
                if ($assigned !== 0) {
                    abort_unless($database->table('staff')->where('staffid', $assigned)->where('active', 1)->exists(), 422);
                }
                abort_unless($database->table('tickets_status')->where('ticketstatusid', 1)->exists(), 422);

                $ticketId = $database->table('tickets')->insertGetId([
                    'userid' => $contact?->userid ?? 0,
                    'contactid' => $contact?->id ?? 0,
                    'email' => $contact?->email ?? trim($data['email']),
                    'name' => $contact ? trim($contact->firstname.' '.$contact->lastname) : trim($data['name']),
                    'department' => $departmentId,
                    'priority' => $data['priority'],
                    'service' => $data['service'] ?? null,
                    'status' => 1,
                    'ticketkey' => bin2hex(random_bytes(16)),
                    'subject' => trim(strip_tags($data['subject'])),
                    'message' => $this->purifier->purify(nl2br(trim($data['message']))),
                    'admin' => $staff->getKey(),
                    'date' => now()->toDateTimeString(),
                    'assigned' => $assigned,
                    'project_id' => 0,
                ]);
                foreach ($files as $file) {
                    $attachment = $this->storage->store('tickets', $ticketId, $file);
                    $stored[] = $attachment;
                    $database->table('ticket_attachments')->insert([
                        'ticketid' => $ticketId,
                        'replyid' => null,
                        'file_name' => $attachment['file_name'],
                        'filetype' => substr((string) $file->getMimeType(), 0, 40),
                        'dateadded' => now()->toDateTimeString(),
                    ]);
                }
                $database->table('activity_log')->insert([
                    'description' => 'New Ticket Created [ID: '.$ticketId.']',
                    'staffid' => (string) $staff->getKey(),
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
