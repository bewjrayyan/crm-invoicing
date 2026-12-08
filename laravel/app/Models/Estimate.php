<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Estimate extends Model
{
    protected $connection = 'legacy';

    protected $table = 'estimates';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'clientid', 'userid');
    }

    public function currencyRecord(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'id');
    }

    public function saleAgent(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'sale_agent', 'staffid');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesItem::class, 'rel_id', 'id')->where('rel_type', 'estimate');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'expirydate' => 'date', 'status' => 'integer', 'number_format' => 'integer'];
    }
}
