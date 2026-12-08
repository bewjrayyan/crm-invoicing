<?php

namespace App\Application\KnowledgeBase;

use App\Models\KnowledgeBaseArticle;
use App\Models\ViewTracking;
use Illuminate\Http\Request;

final class TrackKnowledgeBaseView
{
    public function handle(KnowledgeBaseArticle $article, Request $request): void
    {
        if ($request->user('staff') || str_contains(strtolower((string) $request->userAgent()), 'bitlybot')) {
            return;
        }

        $recent = ViewTracking::query()
            ->where('rel_type', 'kb_article')
            ->where('rel_id', $article->getKey())
            ->where('date', '>=', now()->subHour())
            ->exists();

        if ($recent) {
            return;
        }

        $view = new ViewTracking;
        $view->forceFill([
            'rel_id' => $article->getKey(),
            'rel_type' => 'kb_article',
            'date' => now(),
            'view_ip' => $request->ip(),
        ])->save();
    }
}
