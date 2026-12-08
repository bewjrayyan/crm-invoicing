<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Contract extends Model
{
    protected $connection = 'legacy';

    protected $table = 'contracts';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'client', 'userid');
    }

    public function contractType(): BelongsTo
    {
        return $this->belongsTo(ContractType::class, 'contract_type');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'addedfrom', 'staffid');
    }

    protected function casts(): array
    {
        return [
            'datestart' => 'date',
            'dateend' => 'date',
            'dateadded' => 'datetime',
            'acceptance_date' => 'datetime',
            'last_sent_at' => 'datetime',
            'contract_value' => 'decimal:2',
            'trash' => 'boolean',
            'signed' => 'boolean',
            'marked_as_signed' => 'boolean',
            'not_visible_to_client' => 'boolean',
        ];
    }
}
