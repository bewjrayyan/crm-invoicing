<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LegacyOption extends Model
{
    protected $connection = 'legacy';

    protected $table = 'options';

    protected $guarded = ['*'];

    public $timestamps = false;
}
