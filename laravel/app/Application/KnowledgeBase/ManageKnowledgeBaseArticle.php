<?php

namespace App\Application\KnowledgeBase;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\KnowledgeBaseArticle;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageKnowledgeBaseArticle
{
    public function __construct(
        private LegacyActivityLogger $logger,
        private LegacyHtmlPurifier $purifier,
    ) {}

    /** @return array{MutationResult, KnowledgeBaseArticle} */
    public function handle(array $data, Staff $actor, ?KnowledgeBaseArticle $article = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($data, $actor, $article): array {
            $creating = $article === null;
            $article ??= new KnowledgeBaseArticle;
            $slug = trim((string) ($data['slug'] ?? ''));

            if ($creating) {
                $slug = Str::slug($data['subject']) ?: 'article';
                $matches = KnowledgeBaseArticle::query()->where('slug', 'like', '%'.$slug.'%')->count();
                if ($matches > 0) {
                    $slug .= '-'.($matches + 1);
                }
            }

            $article->forceFill([
                'articlegroup' => (int) $data['articlegroup'],
                'subject' => trim($data['subject']),
                'description' => $this->purifier->purify((string) ($data['description'] ?? '')),
                'slug' => $slug,
                'active' => ! (bool) ($data['disabled'] ?? false),
                'staff_article' => (bool) ($data['staff_article'] ?? false),
            ]);

            if ($creating) {
                $article->datecreated = now();
                $article->article_order = 0;
            }

            if (! $article->isDirty()) {
                return [MutationResult::Unchanged, $article];
            }

            $article->save();
            $this->logger->record($creating
                ? "New Article Added [ArticleID: {$article->getKey()} GroupID: {$article->articlegroup}]"
                : "Article Updated [ArticleID: {$article->getKey()}]", $actor);

            return [$creating ? MutationResult::Created : MutationResult::Updated, $article];
        });
    }
}
