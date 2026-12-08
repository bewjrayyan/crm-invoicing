<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StaffPermission extends Model
{
    protected $connection = 'legacy';

    protected $table = 'staff_permissions';

    protected $primaryKey = 'staff_id';

    protected $guarded = ['*'];

    public $incrementing = false;

    public $timestamps = false;

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id', 'staffid');
    }
}
