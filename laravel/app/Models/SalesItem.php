<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SalesItem extends Model
{
    protected $connection = 'legacy';

    protected $table = 'itemable';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function taxes(): HasMany
    {
        return $this->hasMany(SalesItemTax::class, 'itemid', 'id');
    }
}
