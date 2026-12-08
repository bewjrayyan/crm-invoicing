<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskComment extends Model
{
    protected $connection = 'legacy';

    protected $table = 'task_comments';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function author(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staffid', 'staffid');
    }

    protected function casts(): array
    {
        return ['dateadded' => 'datetime'];
    }
}
