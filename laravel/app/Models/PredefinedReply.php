<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PredefinedReply extends Model
{
    protected $connection = 'legacy';

    protected $table = 'tickets_predefined_replies';

    protected $guarded = ['*'];

    public $timestamps = false;
}
