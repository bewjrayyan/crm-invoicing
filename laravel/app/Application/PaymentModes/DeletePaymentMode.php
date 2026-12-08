<?php

namespace App\Application\PaymentModes;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeletePaymentMode
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(PaymentMode $paymentMode, Staff $staff): MutationResult
    {
        $connection = DB::connection('legacy');
        if ($connection->table('invoicepaymentrecords')->where('paymentmode', (string) $paymentMode->getKey())->exists()
            || $connection->table('expenses')->where('paymentmode', (string) $paymentMode->getKey())->exists()) {
            return MutationResult::Referenced;
        }

        $id = $paymentMode->getKey();
        $connection->transaction(function () use ($paymentMode, $staff, $id): void {
            $paymentMode->delete();
            $this->activityLogger->record("Payment Mode Deleted [{$id}]", $staff);
        });

        return MutationResult::Deleted;
    }
}
