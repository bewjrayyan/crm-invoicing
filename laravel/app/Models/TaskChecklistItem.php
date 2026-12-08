<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TaskChecklistItem extends Model
{
    protected $connection = 'legacy';

    protected $table = 'task_checklist_items';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['finished' => 'boolean', 'dateadded' => 'datetime'];
    }
}
