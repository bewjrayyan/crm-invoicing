<?php

namespace App\Application\Customers;

use App\Models\Contact;
use Illuminate\Support\Facades\DB;

final class TransferEmailTicketsToContact
{
    public function handle(Contact $contact): void
    {
        if (! $contact->email) {
            return;
        }

        // Preserve the original admin-contact creation criteria for tickets and replies.
        foreach (['tickets', 'ticket_replies'] as $table) {
            DB::connection('legacy')->table($table)
                ->where('userid', 0)->where('contactid', 0)->whereNull('admin')
                ->where('email', $contact->email)
                ->update([
                    'email' => null, 'name' => null,
                    'userid' => $contact->userid, 'contactid' => $contact->getKey(),
                ]);
        }
    }
}
