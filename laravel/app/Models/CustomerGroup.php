<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class CustomerGroup extends Model
{
    protected $connection = 'legacy';

    protected $table = 'customers_groups';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_groups', 'groupid', 'customer_id', 'id', 'userid');
    }
}
