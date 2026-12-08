<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

final class Contact extends Authenticatable
{
    use Notifiable;

    protected $connection = 'legacy';

    protected $table = 'contacts';

    protected $guarded = ['*'];

    protected $hidden = [
        'email_verification_key',
        'new_pass_key',
        'password',
    ];

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'userid', 'userid');
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'contract_emails' => 'boolean',
            'credit_note_emails' => 'boolean',
            'datecreated' => 'datetime',
            'email_verification_sent_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'estimate_emails' => 'boolean',
            'invoice_emails' => 'boolean',
            'is_primary' => 'boolean',
            'last_login' => 'datetime',
            'last_password_change' => 'datetime',
            'new_pass_key_requested' => 'datetime',
            'project_emails' => 'boolean',
            'task_emails' => 'boolean',
            'ticket_emails' => 'boolean',
        ];
    }
}
