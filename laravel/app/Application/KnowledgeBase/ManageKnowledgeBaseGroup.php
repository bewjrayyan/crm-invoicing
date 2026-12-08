<?php

namespace App\Application\KnowledgeBase;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageKnowledgeBaseGroup
{
    public function __construct(private LegacyActivityLogger $logger) {}

    /** @return array{MutationResult, KnowledgeBaseGroup} */
    public function handle(array $data, Staff $actor, ?KnowledgeBaseGroup $group = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($data, $actor, $group): array {
            $creating = $group === null;
            $group ??= new KnowledgeBaseGroup;
            $slug = trim((string) ($data['group_slug'] ?? ''));
            if ($creating) {
                $slug = Str::slug($data['name']);
                $matches = KnowledgeBaseGroup::query()->where('group_slug', 'like', '%'.$slug.'%')->count();
                if ($matches > 0) {
                    $slug .= '-'.($matches + 1);
                }
            }
            $group->forceFill([
                'name' => trim($data['name']),
                'group_slug' => $slug,
                'description' => trim((string) ($data['description'] ?? '')),
                'color' => ($data['color'] ?? null) ?: '#28B8DA',
                'group_order' => (int) $data['group_order'],
                'active' => ! (bool) ($data['disabled'] ?? false),
            ]);
            if (! $group->isDirty()) {
                return [MutationResult::Unchanged, $group];
            }
            $group->save();
            $this->logger->record($creating
                ? "New Article Group Added [GroupID: {$group->getKey()}]"
                : "Article Group Updated [GroupID: {$group->getKey()}]", $actor);

            return [$creating ? MutationResult::Created : MutationResult::Updated, $group];
        });
    }
}
