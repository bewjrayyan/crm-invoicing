<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CreditNote extends Model
{
    protected $connection = 'legacy';

    protected $table = 'creditnotes';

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

    public function appliedCredits(): HasMany
    {
        return $this->hasMany(InvoiceAppliedCredit::class, 'credit_id', 'id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(CreditNoteRefund::class, 'credit_note_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesItem::class, 'rel_id', 'id')->where('rel_type', 'credit_note');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'datecreated' => 'datetime', 'status' => 'integer', 'number_format' => 'integer'];
    }
}
