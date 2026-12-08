<?php

namespace App\Application\Support;

use App\Models\Contact;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

final class AddClientTicketReply
{
    public function add(Ticket $ticket, Contact $contact, string $message): int
    {
        return DB::connection('legacy')->transaction(function () use ($ticket, $contact, $message): int {
            $database = DB::connection('legacy');
            $record = $database->table('tickets')->where('ticketid', $ticket->getKey())->lockForUpdate()->first();
            abort_unless($record !== null && (int) $record->userid === (int) $contact->userid, 404);
            abort_unless($record->merged_ticket_id === null, 409);
            $onlyOwn = $database->table('options')->where('name', 'only_show_contact_tickets')->value('value') === '1';
            abort_if($onlyOwn && ! $contact->is_primary && (int) $record->contactid !== (int) $contact->getKey(), 404);
            abort_unless($contact->active && $database->table('contact_permissions')
                ->where('userid', $contact->getKey())->where('permission_id', 5)->exists(), 403);

            $replyId = $database->table('ticket_replies')->insertGetId([
                'ticketid' => $ticket->getKey(),
                'userid' => $contact->userid,
                'contactid' => $contact->getKey(),
                'admin' => null,
                'date' => now()->toDateTimeString(),
                'message' => nl2br(e(trim($message))),
            ]);
            $database->table('tickets')->where('ticketid', $ticket->getKey())->update([
                'lastreply' => now()->toDateTimeString(),
                'status' => (int) $record->status === 2 ? 2 : 1,
                'adminread' => 0,
                'clientread' => 0,
            ]);
            $database->table('activity_log')->insert([
                'description' => 'New Ticket Reply [ReplyID: '.$replyId.']',
                'staffid' => '',
                'date' => now()->toDateTimeString(),
            ]);

            return $replyId;
        }, 3);
    }
}
