<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Role extends Model
{
    protected $connection = 'legacy';

    protected $table = 'roles';

    protected $primaryKey = 'roleid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class, 'role', 'roleid');
    }

    /** @return Attribute<array<string, array<int, string>>, string> */
    protected function permissions(): Attribute
    {
        return Attribute::make(
            get: static function (?string $value): array {
                if ($value === null || $value === '') {
                    return [];
                }

                $permissions = @unserialize($value, ['allowed_classes' => false]);

                return is_array($permissions) ? $permissions : [];
            },
            set: static fn (array $value): string => serialize($value),
        );
    }
}
