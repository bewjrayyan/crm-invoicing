<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InvoicePayment extends Model
{
    protected $connection = 'legacy';

    protected $table = 'invoicepaymentrecords';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoiceid', 'id');
    }

    public function paymentModeRecord(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'paymentmode', 'id');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'daterecorded' => 'datetime'];
    }
}
