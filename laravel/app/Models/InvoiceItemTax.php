<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InvoiceItemTax extends Model
{
    protected $connection = 'legacy';

    protected $table = 'item_tax';

    protected $guarded = ['*'];

    public $timestamps = false;
}
