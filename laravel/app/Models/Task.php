<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Task extends Model
{
    protected $connection = 'legacy';

    protected $table = 'tasks';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'addedfrom', 'staffid');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'task_assigned', 'taskid', 'staffid', 'id', 'staffid');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'task_followers', 'taskid', 'staffid', 'id', 'staffid');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'rel_id', 'id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TaskChecklistItem::class, 'taskid', 'id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class, 'taskid', 'id');
    }

    protected function casts(): array
    {
        return [
            'startdate' => 'date',
            'duedate' => 'date',
            'dateadded' => 'datetime',
            'datefinished' => 'datetime',
            'status' => 'integer',
            'priority' => 'integer',
            'is_public' => 'boolean',
            'is_added_from_contact' => 'boolean',
            'billable' => 'boolean',
            'billed' => 'boolean',
        ];
    }
}
