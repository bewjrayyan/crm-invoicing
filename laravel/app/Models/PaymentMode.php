<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PaymentMode extends Model
{
    protected $connection = 'legacy';

    protected $table = 'payment_modes';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function descriptionForEditing(): string
    {
        return trim(preg_replace('/<br\s*\/?>/i', "\n", (string) $this->description) ?? '');
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'expenses_only' => 'boolean',
            'invoices_only' => 'boolean',
            'selected_by_default' => 'boolean',
            'show_on_pdf' => 'boolean',
        ];
    }
}
