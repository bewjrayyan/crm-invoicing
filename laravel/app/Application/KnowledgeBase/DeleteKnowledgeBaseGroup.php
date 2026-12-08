<?php

namespace App\Application\KnowledgeBase;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;

final class DeleteKnowledgeBaseGroup
{
    public function __construct(private LegacyActivityLogger $logger) {}

    public function handle(KnowledgeBaseGroup $group, Staff $actor): MutationResult
    {
        if ($group->articles()->exists()) {
            return MutationResult::Referenced;
        }
        $group->delete();
        $this->logger->record('Knowledge Base Group Deleted', $actor);

        return MutationResult::Deleted;
    }
}
