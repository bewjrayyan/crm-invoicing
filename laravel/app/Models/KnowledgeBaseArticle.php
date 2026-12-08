<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class KnowledgeBaseArticle extends Model
{
    protected $connection = 'legacy';

    protected $table = 'knowledge_base';

    protected $primaryKey = 'articleid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function group(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseGroup::class, 'articlegroup', 'groupid');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(KnowledgeBaseFeedback::class, 'articleid', 'articleid');
    }

    public function views(): HasMany
    {
        return $this->hasMany(ViewTracking::class, 'rel_id', 'articleid')
            ->where('rel_type', 'kb_article');
    }

    public function scopeVisibleToCustomers(Builder $query): Builder
    {
        return $query->where('active', true)->where('staff_article', false);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'staff_article' => 'boolean', 'datecreated' => 'datetime', 'article_order' => 'integer'];
    }
}
