<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

final class Staff extends Authenticatable
{
    use Notifiable;

    protected $connection = 'legacy';

    protected $table = 'staff';

    protected $primaryKey = 'staffid';

    protected $guarded = ['*'];

    protected $hidden = [
        'google_auth_secret',
        'mail_password',
        'new_pass_key',
        'password',
        'two_factor_auth_code',
    ];

    public $timestamps = false;

    public function staffRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'roleid', 'staffRole');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(StaffPermission::class, 'staff_id', 'staffid');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members', 'staff_id', 'project_id', 'staffid', 'id');
    }

    public function canPerform(string $capability, ?string $feature = null): bool
    {
        if ($this->admin) {
            return true;
        }

        return $this->permissions()
            ->where('capability', $capability)
            ->when($feature !== null, fn ($query) => $query->where('feature', $feature))
            ->exists();
    }

    public function isAdministrator(): bool
    {
        return $this->admin;
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'admin' => 'boolean',
            'birthday' => 'date',
            'datecreated' => 'datetime',
            'date_update' => 'date',
            'days_for_identity' => 'date',
            'hourly_rate' => 'decimal:2',
            'is_not_staff' => 'boolean',
            'last_activity' => 'datetime',
            'last_login' => 'datetime',
            'last_password_change' => 'datetime',
            'new_pass_key_requested' => 'datetime',
            'two_factor_auth_code_requested' => 'datetime',
            'two_factor_auth_enabled' => 'integer',
        ];
    }
}
