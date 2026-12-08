<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeadSource extends Model
{
    protected $connection = 'legacy';

    protected $table = 'leads_sources';

    protected $guarded = ['*'];

    public $timestamps = false;
}
