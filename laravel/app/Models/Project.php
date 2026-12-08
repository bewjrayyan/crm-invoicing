<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Project extends Model
{
    protected $connection = 'legacy';

    protected $table = 'projects';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'clientid', 'userid');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'project_members', 'project_id', 'staff_id', 'id', 'staffid');
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'deadline' => 'date',
            'project_created' => 'date',
            'date_finished' => 'datetime',
            'status' => 'integer',
            'progress' => 'integer',
        ];
    }
}
