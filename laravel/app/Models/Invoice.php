<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Invoice extends Model
{
    protected $connection = 'legacy';

    protected $table = 'invoices';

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
        return $this->hasMany(InvoiceItem::class, 'rel_id', 'id')->where('rel_type', 'invoice');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class, 'invoiceid', 'id');
    }

    public function appliedCredits(): HasMany
    {
        return $this->hasMany(InvoiceAppliedCredit::class, 'invoice_id', 'id');
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'duedate' => 'date',
            'datecreated' => 'datetime',
            'datesend' => 'datetime',
            'status' => 'integer',
            'number_format' => 'integer',
            'sent' => 'boolean',
            'recurring' => 'integer',
        ];
    }
}
