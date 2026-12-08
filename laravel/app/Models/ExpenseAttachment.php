<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ExpenseAttachment extends Model
{
    protected $connection = 'legacy';

    protected $table = 'files';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'rel_id', 'id')->where('rel_type', 'expense');
    }

    protected function casts(): array
    {
        return ['dateadded' => 'datetime'];
    }
}
