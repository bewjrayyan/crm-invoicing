<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ViewTracking extends Model
{
    protected $connection = 'legacy';

    protected $table = 'views_tracking';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['rel_id' => 'integer', 'date' => 'datetime'];
    }
}
