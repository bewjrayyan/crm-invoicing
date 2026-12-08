<?php

namespace App\Application\PaymentModes;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyTextFormatter;
use App\Models\PaymentMode;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManagePaymentMode
{
    public function __construct(
        private LegacyActivityLogger $activityLogger,
        private LegacyTextFormatter $textFormatter,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, Staff $staff, ?PaymentMode $paymentMode = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $paymentMode, $staff): MutationResult {
            $isCreating = $paymentMode === null;
            $paymentMode ??= new PaymentMode;
            $description = trim((string) ($attributes['description'] ?? ''));
            $paymentMode->forceFill([
                'name' => trim((string) $attributes['name']),
                'description' => $description === '' ? null : $this->textFormatter->lineBreaksPreservingHtml($description),
                'active' => (bool) ($attributes['active'] ?? false),
                'expenses_only' => (bool) ($attributes['expenses_only'] ?? false),
                'invoices_only' => (bool) ($attributes['invoices_only'] ?? false),
                'show_on_pdf' => (bool) ($attributes['show_on_pdf'] ?? false),
                'selected_by_default' => (bool) ($attributes['selected_by_default'] ?? false),
            ]);

            if (! $paymentMode->isDirty()) {
                return MutationResult::Unchanged;
            }

            $paymentMode->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Payment Mode Added [ID: {$paymentMode->getKey()}, Name:{$paymentMode->name}]"
                    : "Payment Mode Updated [ID: {$paymentMode->getKey()}, Name:{$paymentMode->name}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }
}
