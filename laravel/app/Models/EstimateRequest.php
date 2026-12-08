<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EstimateRequest extends Model
{
    protected $connection = 'legacy';

    protected $table = 'estimate_requests';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function statusRecord(): BelongsTo
    {
        return $this->belongsTo(EstimateRequestStatus::class, 'status');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned', 'staffid');
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(EstimateRequestForm::class, 'from_form_id');
    }

    protected function casts(): array
    {
        return [
            'date_added' => 'datetime',
            'last_status_change' => 'datetime',
            'date_estimated' => 'datetime',
        ];
    }
}
