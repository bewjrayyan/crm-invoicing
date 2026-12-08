<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Expense extends Model
{
    protected $connection = 'legacy';

    protected $table = 'expenses';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category', 'id');
    }

    public function currencyRecord(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'clientid', 'userid');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoiceid', 'id');
    }

    public function paymentModeRecord(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'paymentmode', 'id');
    }

    public function firstTax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax', 'id');
    }

    public function secondTax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax2', 'id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(ExpenseAttachment::class, 'rel_id', 'id')->where('rel_type', 'expense')->orderBy('id');
    }

    public function childExpenses(): HasMany
    {
        return $this->hasMany(self::class, 'recurring_from', 'id');
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'dateadded' => 'datetime',
            'last_recurring_date' => 'date',
            'billable' => 'boolean',
            'recurring' => 'boolean',
            'tax' => 'integer',
            'tax2' => 'integer',
        ];
    }
}
