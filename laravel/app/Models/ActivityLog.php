<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ActivityLog extends Model
{
    protected $connection = 'legacy';

    protected $table = 'activity_log';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'date' => 'datetime',
        ];
    }
}
