<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Ticket extends Model
{
    protected $connection = 'legacy';

    protected $table = 'tickets';

    protected $primaryKey = 'ticketid';

    protected $guarded = ['*'];

    protected $hidden = ['ticketkey'];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'userid', 'userid');
    }

    public function departmentRecord(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department', 'departmentid');
    }

    public function statusRecord(): BelongsTo
    {
        return $this->belongsTo(TicketStatus::class, 'status', 'ticketstatusid');
    }

    public function priorityRecord(): BelongsTo
    {
        return $this->belongsTo(TicketPriority::class, 'priority', 'priorityid');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class, 'ticketid', 'ticketid');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class, 'ticketid', 'ticketid');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class, 'rel_id', 'ticketid')->where('rel_type', 'ticket');
    }

    protected function casts(): array
    {
        return ['date' => 'datetime', 'lastreply' => 'datetime'];
    }
}
