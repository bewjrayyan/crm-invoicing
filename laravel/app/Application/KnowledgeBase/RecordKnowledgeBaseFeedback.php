<?php

namespace App\Application\KnowledgeBase;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseFeedback;

final class RecordKnowledgeBaseFeedback
{
    /** @return array{success: bool, message: string} */
    public function handle(KnowledgeBaseArticle $article, bool $answer, string $ip): array
    {
        $recent = KnowledgeBaseFeedback::query()
            ->where('ip', $ip)
            ->where('articleid', $article->getKey())
            ->where('date', '>=', now()->subDay())
            ->exists();

        if ($recent) {
            return ['success' => false, 'message' => 'You can vote on this article only once every 24 hours.'];
        }

        $feedback = new KnowledgeBaseFeedback;
        $feedback->forceFill([
            'articleid' => $article->getKey(),
            'answer' => $answer,
            'ip' => $ip,
            'date' => now(),
        ])->save();

        return ['success' => true, 'message' => 'Thank you for your feedback.'];
    }
}
