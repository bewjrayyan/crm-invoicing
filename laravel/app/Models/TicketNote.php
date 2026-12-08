<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TicketNote extends Model
{
    protected $connection = 'legacy';

    protected $table = 'notes';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function author(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'addedfrom', 'staffid');
    }

    protected function casts(): array
    {
        return ['dateadded' => 'datetime', 'date_contacted' => 'datetime'];
    }
}
