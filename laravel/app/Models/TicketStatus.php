<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TicketStatus extends Model
{
    protected $connection = 'legacy';

    protected $table = 'tickets_status';

    protected $primaryKey = 'ticketstatusid';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['isdefault' => 'boolean', 'statusorder' => 'integer'];
    }
}
