<?php

namespace App\Application\Support;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\PredefinedReply;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManagePredefinedReply
{
    public function __construct(
        private LegacyActivityLogger $activityLogger,
        private LegacyHtmlPurifier $purifier,
    ) {}

    /** @return array{MutationResult, PredefinedReply} */
    public function handle(string $name, string $message, Staff $staff, ?PredefinedReply $reply = null): array
    {
        return DB::connection('legacy')->transaction(function () use ($name, $message, $staff, $reply): array {
            $isCreating = $reply === null;
            $reply ??= new PredefinedReply;
            $reply->forceFill([
                'name' => trim($name),
                'message' => $this->purifier->purify($message),
            ]);
            if (! $reply->isDirty()) {
                return [MutationResult::Unchanged, $reply];
            }
            $reply->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Predefined Reply Added [ID: {$reply->getKey()}, {$reply->name}]"
                    : "Predefined Reply Updated [ID: {$reply->getKey()}, {$reply->name}]",
                $staff,
            );

            return [$isCreating ? MutationResult::Created : MutationResult::Updated, $reply];
        });
    }
}
