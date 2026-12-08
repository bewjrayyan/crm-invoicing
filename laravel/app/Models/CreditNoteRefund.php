<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CreditNoteRefund extends Model
{
    protected $connection = 'legacy';

    protected $table = 'creditnote_refunds';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['refunded_on' => 'date', 'created_at' => 'datetime'];
    }
}
