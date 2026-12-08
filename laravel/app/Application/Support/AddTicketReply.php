<?php

namespace App\Application\Support;

use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Staff;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

final class AddTicketReply
{
    public function __construct(private readonly LegacyHtmlPurifier $purifier) {}

    /** @param array<int, array{path: string, file_name: string, filetype: string}> $attachments */
    public function add(Ticket $ticket, Staff $staff, string $message, int $status, array $attachments = []): int
    {
        return DB::connection('legacy')->transaction(function () use ($ticket, $staff, $message, $status, $attachments): int {
            $database = DB::connection('legacy');
            $record = $database->table('tickets')->where('ticketid', $ticket->getKey())->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            abort_if($record->merged_ticket_id !== null, 409, 'Reply through the primary ticket.');
            if (! $staff->isAdministrator()
                && $database->table('options')->where('name', 'staff_access_only_assigned_departments')->value('value') === '1') {
                abort_unless($database->table('staff_departments')->where('staffid', $staff->getKey())
                    ->where('departmentid', $record->department)->exists(), 403);
            }
            abort_unless($database->table('tickets_status')->where('ticketstatusid', $status)->exists(), 422);

            $hasStaffReply = $database->table('ticket_replies')->where('ticketid', $ticket->getKey())
                ->whereNotNull('admin')->exists();
            $replyId = $database->table('ticket_replies')->insertGetId([
                'ticketid' => $ticket->getKey(),
                'userid' => 0,
                'contactid' => 0,
                'admin' => $staff->getKey(),
                'date' => now()->toDateTimeString(),
                'message' => $this->purifier->purify(nl2br(trim($message))),
            ]);
            foreach ($attachments as $attachment) {
                $database->table('ticket_attachments')->insert([
                    'ticketid' => $ticket->getKey(),
                    'replyid' => $replyId,
                    'file_name' => $attachment['file_name'],
                    'filetype' => $attachment['filetype'],
                    'dateadded' => now()->toDateTimeString(),
                ]);
            }

            $updates = [
                'lastreply' => now()->toDateTimeString(),
                'status' => $status,
                'adminread' => 0,
                'clientread' => 0,
                'staff_id_replying' => null,
            ];
            if (! $hasStaffReply && (int) $record->assigned === 0
                && $database->table('options')->where('name', 'automatically_assign_ticket_to_first_staff_responding')->value('value') === '1') {
                $updates['assigned'] = $staff->getKey();
            }
            $database->table('tickets')->where('ticketid', $ticket->getKey())->update($updates);
            $database->table('activity_log')->insert([
                'description' => 'New Ticket Reply [ReplyID: '.$replyId.']',
                'staffid' => (string) $staff->getKey(),
                'date' => now()->toDateTimeString(),
            ]);

            return $replyId;
        }, 3);
    }
}
