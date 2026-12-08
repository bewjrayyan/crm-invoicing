<?php

namespace App\Http\Controllers\Admin;

use App\Application\Sales\SalesDocumentPresentation;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Estimate;
use App\Models\LegacyOption;
use App\Models\Staff;
use App\Services\PrivateAttachmentStorage;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EstimateDirectoryController extends Controller
{
    public function index(Request $request, SalesDocumentPresentation $presentation): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([1, 2, 3, 4, 5])],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = isset($validated['status']) ? (int) $validated['status'] : null;
        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;
        $estimates = $this->visibleEstimates($staff)
            ->with(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('formatted_number', 'like', '%'.$search.'%')->orWhere('reference_no', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $query->orWhere('number', (int) $search);
                }
            }))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($clientId !== null, fn (Builder $query) => $query->where('clientid', $clientId))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();

        return view('admin.estimates.index', compact('estimates', 'presentation', 'padding', 'removeZeroDecimals', 'search', 'status', 'clientId'));
    }

    public function show(Request $request, Estimate $estimate, SalesDocumentPresentation $presentation, PrivateAttachmentStorage $storage): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleEstimates($staff)->whereKey($estimate->getKey())->exists(), 403);
        $estimate->load(['customer:userid,company', 'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement', 'saleAgent:staffid,firstname,lastname', 'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id')]);
        $estimateId = (int) $estimate->getKey();
        $activity = Schema::connection('legacy')->hasTable('sales_activity')
            ? DB::connection('legacy')->table('sales_activity')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->orderByDesc('id')->limit(20)->get(['id', 'description', 'full_name', 'date'])
            : collect();
        $tasks = collect();
        $reminders = collect();
        $notes = collect();
        $trackedEmails = collect();
        $views = collect();
        $attachments = collect();
        if (Schema::connection('legacy')->hasTable('tasks')) {
            $taskQuery = DB::connection('legacy')->table('tasks')->where('rel_type', 'estimate')->where('rel_id', $estimateId);
            if (! $staff->canPerform('view', 'tasks')) {
                $taskQuery->where(function ($query) use ($staff): void {
                    $query->where(function ($query) use ($staff): void {
                        $query->where('addedfrom', $staff->getKey())->where('is_added_from_contact', false);
                    })->orWhere('is_public', true);
                    if (Schema::connection('legacy')->hasTable('task_assigned')) {
                        $query->orWhereIn('id', DB::connection('legacy')->table('task_assigned')
                            ->select('taskid')->where('staffid', $staff->getKey()));
                    }
                    if (Schema::connection('legacy')->hasTable('task_followers')) {
                        $query->orWhereIn('id', DB::connection('legacy')->table('task_followers')
                            ->select('taskid')->where('staffid', $staff->getKey()));
                    }
                });
            }
            $tasks = $taskQuery->orderByDesc('dateadded')->limit(50)->get(['id', 'name', 'status', 'duedate']);
        }
        if (Schema::connection('legacy')->hasTable('reminders')) {
            $reminders = DB::connection('legacy')->table('reminders')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->where(fn ($query) => $query->where('staff', $staff->getKey())->orWhere('creator', $staff->getKey()))
                ->orderByDesc('date')->limit(50)->get(['id', 'description', 'date', 'isnotified']);
        }
        if (Schema::connection('legacy')->hasTable('notes')) {
            $notes = DB::connection('legacy')->table('notes')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->orderByDesc('dateadded')->limit(50)->get(['id', 'description', 'dateadded', 'addedfrom']);
        }
        if (Schema::connection('legacy')->hasTable('tracked_mails')) {
            $trackedEmails = DB::connection('legacy')->table('tracked_mails')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->orderByDesc('date')->limit(50)->get(['id', 'subject', 'email', 'date']);
        }
        if (Schema::connection('legacy')->hasTable('views_tracking')) {
            $views = DB::connection('legacy')->table('views_tracking')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->orderByDesc('date')->limit(50)->get(['id', 'date', 'view_ip']);
        }
        if (Schema::connection('legacy')->hasTable('files')) {
            $attachments = DB::connection('legacy')->table('files')->where('rel_type', 'estimate')->where('rel_id', $estimateId)
                ->orderByDesc('id')->limit(100)->get(['id', 'file_name', 'external', 'dateadded', 'visible_to_customer', 'staffid']);
        }
        $downloadableAttachmentIds = $attachments
            ->filter(fn (object $attachment): bool => $storage->path('estimates', $estimateId, $attachment) !== null)
            ->pluck('id')->all();
        $currency = $estimate->currencyRecord;
        if (! $currency && (int) $estimate->currency === 0) {
            $currency = Currency::query()->where('isdefault', 1)->first();
        }
        $countryLabels = collect();
        $countryIds = collect([$estimate->billing_country, $estimate->shipping_country])
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)->map(fn ($id): int => (int) $id)->unique();
        if ($countryIds->isNotEmpty()
            && Schema::connection('legacy')->hasTable('countries')
            && Schema::connection('legacy')->hasColumns('countries', ['country_id', 'short_name'])) {
            $countryLabels = DB::connection('legacy')->table('countries')
                ->whereIn('country_id', $countryIds)->pluck('short_name', 'country_id');
        }
        $billingAddressLines = $presentation->addressLines(
            $estimate->billing_street,
            $estimate->billing_city,
            $estimate->billing_state,
            $estimate->billing_zip,
            $countryLabels->get((int) $estimate->billing_country),
        );
        $shippingAddressLines = $presentation->addressLines(
            $estimate->shipping_street,
            $estimate->shipping_city,
            $estimate->shipping_state,
            $estimate->shipping_zip,
            $countryLabels->get((int) $estimate->shipping_country),
        );
        $company = $this->companyOptions();
        $showSaleAgent = LegacyOption::query()->where('name', 'show_sale_agent_on_estimates')->value('value') === '1';
        $padding = $this->padding();
        $removeZeroDecimals = $this->removeZeroDecimals();

        return view('admin.estimates.show', compact(
            'estimate', 'presentation', 'padding', 'removeZeroDecimals', 'currency', 'company',
            'activity', 'tasks', 'reminders', 'notes', 'trackedEmails', 'views', 'attachments',
            'downloadableAttachmentIds', 'showSaleAgent', 'billingAddressLines', 'shippingAddressLines',
        ));
    }

    public function pdf(Request $request, Estimate $estimate, SalesDocumentPresentation $presentation): Response
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleEstimates($staff)->whereKey($estimate->getKey())->exists(), 403);
        $estimate->load([
            'customer:userid,company',
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
        ]);
        $currency = $estimate->currencyRecord;
        if (! $currency && (int) $estimate->currency === 0) {
            $currency = Currency::query()->where('isdefault', 1)->first();
        }
        $padding = $this->padding();
        $options = new Options;
        $options->setChroot(resource_path('views'));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.estimates.pdf', [
            'estimate' => $estimate,
            'presentation' => $presentation,
            'currency' => $currency,
            'company' => $this->companyOptions(),
            'padding' => $padding,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $number = $presentation->estimateNumber($estimate, $padding);
        $filename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) ?? '', '.-') ?: 'estimate-'.$estimate->getKey();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function downloadAttachment(Request $request, Estimate $estimate, int $attachment, PrivateAttachmentStorage $storage): BinaryFileResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $this->authorizeDirectory($staff);
        abort_unless($this->visibleEstimates($staff)->whereKey($estimate->getKey())->exists(), 403);
        $file = DB::connection('legacy')->table('files')
            ->where('id', $attachment)->where('rel_type', 'estimate')->where('rel_id', $estimate->getKey())
            ->first(['file_name', 'external']);
        abort_unless($file !== null, 404);
        $path = $storage->path('estimates', (int) $estimate->getKey(), $file);
        abort_unless($path !== null, 404);

        $response = response()->download($path, $file->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function authorizeDirectory(Staff $staff): void
    {
        abort_unless($staff->canPerform('view', 'estimates') || $staff->canPerform('view_own', 'estimates') || $this->assignedVisible(), 403);
    }

    private function visibleEstimates(Staff $staff): Builder
    {
        $query = Estimate::query();
        if ($staff->canPerform('view', 'estimates')) {
            return $query;
        }

        $own = $staff->canPerform('view_own', 'estimates');
        $assigned = $this->assignedVisible();

        return $query->where(function (Builder $query) use ($staff, $own, $assigned): void {
            if ($own) {
                $query->where('addedfrom', $staff->getKey());
            }
            if ($assigned) {
                $query->{$own ? 'orWhere' : 'where'}('sale_agent', $staff->getKey());
            }
        });
    }

    private function assignedVisible(): bool
    {
        return LegacyOption::query()->where('name', 'allow_staff_view_estimates_assigned')->value('value') === '1';
    }

    private function padding(): int
    {
        return (int) (LegacyOption::query()->where('name', 'number_padding_prefixes')->value('value') ?? 4);
    }

    private function removeZeroDecimals(): bool
    {
        return LegacyOption::query()->where('name', 'remove_decimals_on_zero')->value('value') === '1';
    }

    /**
     * @return array<string, string>
     */
    private function companyOptions(): array
    {
        return LegacyOption::query()->whereIn('name', [
            'invoice_company_name', 'invoice_company_address', 'invoice_company_city',
            'invoice_company_postal_code', 'invoice_company_phonenumber', 'company_vat',
        ])->pluck('value', 'name')->all();
    }
}
