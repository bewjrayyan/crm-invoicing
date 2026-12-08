<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InvoiceAppliedCredit extends Model
{
    protected $connection = 'legacy';

    protected $table = 'credits';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['date' => 'date', 'date_applied' => 'datetime'];
    }
}
