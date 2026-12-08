<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TicketPriority extends Model
{
    protected $connection = 'legacy';

    protected $table = 'tickets_priorities';

    protected $primaryKey = 'priorityid';

    protected $guarded = ['*'];

    public $timestamps = false;
}
