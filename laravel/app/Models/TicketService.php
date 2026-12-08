<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TicketService extends Model
{
    protected $connection = 'legacy';

    protected $table = 'services';

    protected $primaryKey = 'serviceid';

    protected $guarded = ['*'];

    public $timestamps = false;
}
