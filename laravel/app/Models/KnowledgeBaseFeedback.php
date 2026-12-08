<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class KnowledgeBaseFeedback extends Model
{
    protected $connection = 'legacy';

    protected $table = 'knowedge_base_article_feedback';

    protected $primaryKey = 'articleanswerid';

    protected $guarded = ['*'];

    public $timestamps = false;

    public function article(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseArticle::class, 'articleid', 'articleid');
    }

    protected function casts(): array
    {
        return ['answer' => 'boolean', 'date' => 'datetime'];
    }
}
