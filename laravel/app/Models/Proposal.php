<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Proposal extends Model
{
    protected $connection = 'legacy';

    protected $table = 'proposals';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function currencyRecord(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned', 'staffid');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesItem::class, 'rel_id', 'id')->where('rel_type', 'proposal');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'open_till' => 'date', 'status' => 'integer'];
    }
}
