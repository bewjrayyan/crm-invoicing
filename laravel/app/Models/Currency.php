<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Currency extends Model
{
    protected $connection = 'legacy';

    protected $table = 'currencies';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'isdefault' => 'boolean',
        ];
    }
}
