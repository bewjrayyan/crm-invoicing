<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Lead extends Model
{
    protected $connection = 'legacy';

    protected $table = 'leads';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function leadStatus(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'status');
    }

    public function leadSource(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned', 'staffid');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'addedfrom', 'staffid');
    }

    protected function casts(): array
    {
        return [
            'dateadded' => 'datetime',
            'lastcontact' => 'datetime',
            'last_status_change' => 'datetime',
            'date_converted' => 'datetime',
            'is_public' => 'boolean',
            'lost' => 'boolean',
            'junk' => 'boolean',
            'lead_value' => 'decimal:2',
        ];
    }
}
