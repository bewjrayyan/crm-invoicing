<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EstimateRequestForm extends Model
{
    protected $connection = 'legacy';

    protected $table = 'estimate_request_forms';

    protected $guarded = ['*'];

    public $timestamps = false;
}
