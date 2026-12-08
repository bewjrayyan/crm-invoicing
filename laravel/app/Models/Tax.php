<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Tax extends Model
{
    protected $connection = 'legacy';

    protected $table = 'taxes';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'taxrate' => 'decimal:2',
        ];
    }
}
