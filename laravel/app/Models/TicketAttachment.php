<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TicketAttachment extends Model
{
    protected $connection = 'legacy';

    protected $table = 'ticket_attachments';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticketid', 'ticketid');
    }

    protected function casts(): array
    {
        return ['dateadded' => 'datetime'];
    }
}
