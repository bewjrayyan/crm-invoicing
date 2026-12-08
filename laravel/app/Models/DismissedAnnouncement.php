<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DismissedAnnouncement extends Model
{
    protected $connection = 'legacy';

    protected $table = 'dismissed_announcements';

    protected $primaryKey = 'dismissedannouncementid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class, 'announcementid', 'announcementid');
    }

    protected function casts(): array
    {
        return ['staff' => 'boolean'];
    }
}
