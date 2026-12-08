<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Announcement extends Model
{
    protected $connection = 'legacy';

    protected $table = 'announcements';

    protected $primaryKey = 'announcementid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function dismissals(): HasMany
    {
        return $this->hasMany(DismissedAnnouncement::class, 'announcementid', 'announcementid');
    }

    protected function casts(): array
    {
        return [
            'dateadded' => 'datetime',
            'showname' => 'boolean',
            'showtostaff' => 'boolean',
            'showtousers' => 'boolean',
        ];
    }
}
