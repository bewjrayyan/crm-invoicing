<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TicketReply extends Model
{
    protected $connection = 'legacy';

    protected $table = 'ticket_replies';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticketid', 'ticketid');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class, 'replyid', 'id');
    }

    protected function casts(): array
    {
        return ['date' => 'datetime'];
    }
}
