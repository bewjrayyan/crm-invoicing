<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Department extends Model
{
    protected $connection = 'legacy';

    protected $table = 'departments';

    protected $primaryKey = 'departmentid';

    protected $guarded = ['*'];

    protected $hidden = ['password'];

    public $timestamps = false;

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(
            Staff::class,
            'staff_departments',
            'departmentid',
            'staffid',
            'departmentid',
            'staffid',
        );
    }

    protected function casts(): array
    {
        return [
            'delete_after_import' => 'boolean',
            'email_from_header' => 'boolean',
            'hidefromclient' => 'boolean',
        ];
    }
}
