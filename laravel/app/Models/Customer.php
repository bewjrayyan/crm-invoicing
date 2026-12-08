<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Customer extends Model
{
    protected $connection = 'legacy';

    protected $table = 'clients';

    protected $primaryKey = 'userid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'userid', 'userid');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_groups', 'customer_id', 'groupid', 'userid', 'id');
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'datecreated' => 'datetime',
            'registration_confirmed' => 'boolean',
            'show_primary_contact' => 'boolean',
        ];
    }
}
