<?php

namespace App\Application\PaymentModes;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\PaymentMode;
use App\Models\Staff;

final class SetPaymentModeActive
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(PaymentMode $paymentMode, bool $active, Staff $staff): MutationResult
    {
        $paymentMode->forceFill(['active' => $active]);
        if (! $paymentMode->isDirty()) {
            return MutationResult::Unchanged;
        }

        $paymentMode->save();
        $status = $active ? 1 : 0;
        $this->activityLogger->record(
            "Payment Mode Status Changed [ModeID: {$paymentMode->getKey()} Status(Active/Inactive): {$status}]",
            $staff,
        );

        return MutationResult::Updated;
    }
}
