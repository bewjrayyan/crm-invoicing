<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ContractType extends Model
{
    protected $connection = 'legacy';

    protected $table = 'contracts_types';

    protected $guarded = ['*'];

    public $timestamps = false;
}
