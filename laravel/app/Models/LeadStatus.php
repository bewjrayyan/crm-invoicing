<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeadStatus extends Model
{
    protected $connection = 'legacy';

    protected $table = 'leads_status';

    protected $guarded = ['*'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['isdefault' => 'boolean', 'statusorder' => 'integer'];
    }
}
