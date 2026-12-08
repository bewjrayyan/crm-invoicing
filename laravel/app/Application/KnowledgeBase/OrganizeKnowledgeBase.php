<?php

namespace App\Application\KnowledgeBase;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class OrganizeKnowledgeBase
{
    public function __construct(private LegacyActivityLogger $logger) {}

    public function setArticleStatus(KnowledgeBaseArticle $article, bool $active, Staff $actor): void
    {
        $article->forceFill(['active' => $active])->save();
        $this->logger->record("Article Status Changed [ArticleID: {$article->getKey()} Status: ".(int) $active.']', $actor);
    }

    /** @param array<int, array{0: int|string, 1: int|string}> $order */
    public function reorderArticles(array $order, int $groupId): bool
    {
        return DB::connection('legacy')->transaction(function () use ($order, $groupId): bool {
            $changed = false;
            foreach ($order as $item) {
                $changed = KnowledgeBaseArticle::query()->whereKey((int) $item[0])->update([
                    'article_order' => (int) $item[1],
                    'articlegroup' => $groupId,
                ]) > 0 || $changed;
            }

            return $changed;
        });
    }

    /** @param array<int, array{0: int|string, 1: int|string}> $order */
    public function reorderGroups(array $order): void
    {
        DB::connection('legacy')->transaction(function () use ($order): void {
            foreach ($order as $item) {
                KnowledgeBaseGroup::query()->whereKey((int) $item[0])->update(['group_order' => (int) $item[1]]);
            }
        });
    }

    public function updateGroupColor(KnowledgeBaseGroup $group, string $color): void
    {
        $group->forceFill(['color' => $color])->save();
    }

    public function setGroupStatus(KnowledgeBaseGroup $group, bool $active, Staff $actor): void
    {
        $group->forceFill(['active' => $active])->save();
        $this->logger->record("Article Status Changed [GroupID: {$group->getKey()} Status: ".(int) $active.']', $actor);
    }
}
