<?php

namespace App\Application\KnowledgeBase;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\KnowledgeBaseArticle;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteKnowledgeBaseArticle
{
    public function __construct(private LegacyActivityLogger $logger) {}

    public function handle(KnowledgeBaseArticle $article, Staff $actor): void
    {
        DB::connection('legacy')->transaction(function () use ($article, $actor): void {
            $id = (int) $article->getKey();
            $article->delete();
            DB::connection('legacy')->table('knowedge_base_article_feedback')->where('articleid', $id)->delete();
            DB::connection('legacy')->table('views_tracking')->where('rel_type', 'kb_article')->where('rel_id', $id)->delete();
            $this->logger->record("Article Deleted [ArticleID: {$id}]", $actor);
        });
    }
}
