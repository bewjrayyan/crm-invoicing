<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class InvoiceItem extends Model
{
    protected $connection = 'legacy';

    protected $table = 'itemable';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function taxes(): HasMany
    {
        return $this->hasMany(InvoiceItemTax::class, 'itemid', 'id')->where('rel_type', 'invoice');
    }
}
