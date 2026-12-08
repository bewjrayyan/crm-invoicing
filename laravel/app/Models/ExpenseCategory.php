<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ExpenseCategory extends Model
{
    protected $connection = 'legacy';

    protected $table = 'expenses_categories';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function descriptionForEditing(): string
    {
        return trim(preg_replace('/<br\s*\/?>/i', "\n", (string) $this->description) ?? '');
    }
}
