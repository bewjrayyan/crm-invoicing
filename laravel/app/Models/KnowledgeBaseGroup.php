<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class KnowledgeBaseGroup extends Model
{
    protected $connection = 'legacy';

    protected $table = 'knowledge_base_groups';

    protected $primaryKey = 'groupid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function articles(): HasMany
    {
        return $this->hasMany(KnowledgeBaseArticle::class, 'articlegroup', 'groupid');
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'group_order' => 'integer'];
    }
}
