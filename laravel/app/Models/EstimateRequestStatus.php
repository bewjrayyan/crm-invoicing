<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EstimateRequestStatus extends Model
{
    protected $connection = 'legacy';

    protected $table = 'estimate_request_status';

    protected $guarded = ['*'];

    public $timestamps = false;
}
