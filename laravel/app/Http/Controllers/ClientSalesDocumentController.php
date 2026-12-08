<?php

namespace App\Http\Controllers;

use App\Application\Sales\SalesDocumentPresentation;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Estimate;
use App\Models\LegacyOption;
use App\Models\Proposal;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ClientSalesDocumentController extends Controller
{
    public function estimates(Request $request, SalesDocumentPresentation $presentation, ?int $status = null): View
    {
        $contact = $this->authorizedContact($request, 2);
        abort_if($status !== null && ! in_array($status, [1, 2, 3, 4, 5], true), 404);
        $search = $this->search($request);
        $estimates = $this->visibleEstimates($contact)
            ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('formatted_number', 'like', '%'.$search.'%')
                    ->orWhere('reference_no', 'like', '%'.$search.'%');
            }))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('client.sales.index', [
            'kind' => 'estimates', 'documents' => $estimates, 'presentation' => $presentation,
            'padding' => $this->padding(), 'prefix' => '', 'search' => $search,
            'status' => $status, 'hideDraft' => $this->hideEstimateDraft(),
            'removeZeroDecimals' => $this->removeZeroDecimals(), 'baseCurrency' => null,
        ]);
    }

    public function estimate(Request $request, Estimate $estimate, SalesDocumentPresentation $presentation): View
    {
        $this->authorizeEstimate($request, $estimate);
        $this->loadEstimateDetails($estimate);

        return view('client.sales.show', [
            'kind' => 'estimates', 'document' => $estimate, 'presentation' => $presentation,
            'number' => $presentation->estimateNumber($estimate, $this->padding()),
            'currency' => (int) $estimate->currency === 0 ? Currency::query()->where('isdefault', 1)->first() : $estimate->currencyRecord,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'safeContent' => null,
        ]);
    }

    public function estimatePdf(Request $request, Estimate $estimate, SalesDocumentPresentation $presentation): Response
    {
        $this->authorizeEstimate($request, $estimate);
        $this->loadEstimateDetails($estimate);
        $padding = $this->padding();
        $number = $presentation->estimateNumber($estimate, $padding);

        return $this->documentPdf($request, 'admin.estimates.pdf', [
            'estimate' => $estimate,
            'presentation' => $presentation,
            'currency' => (int) $estimate->currency === 0 ? Currency::query()->where('isdefault', 1)->first() : $estimate->currencyRecord,
            'company' => $this->companyDetails(),
            'padding' => $padding,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ], $number, 'estimate-'.$estimate->getKey());
    }

    public function proposals(Request $request, SalesDocumentPresentation $presentation, ?int $status = null): View
    {
        $contact = $this->authorizedContact($request, 4);
        abort_if($status !== null && ! in_array($status, [1, 2, 3, 4, 5, 6], true), 404);
        $search = $this->search($request);
        $proposals = $this->visibleProposals($contact)
            ->with('currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('client.sales.index', [
            'kind' => 'proposals', 'documents' => $proposals, 'presentation' => $presentation,
            'padding' => $this->padding(), 'prefix' => $this->option('proposal_number_prefix', 'PRO-'),
            'search' => $search, 'status' => $status, 'hideDraft' => $this->hideProposalDraft(),
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'baseCurrency' => Currency::query()->where('isdefault', 1)->first(),
        ]);
    }

    public function proposal(Request $request, Proposal $proposal, SalesDocumentPresentation $presentation, LegacyHtmlPurifier $purifier): View
    {
        $this->authorizeProposal($request, $proposal);
        $this->loadProposalDetails($proposal);

        return view('client.sales.show', [
            'kind' => 'proposals', 'document' => $proposal, 'presentation' => $presentation,
            'number' => $presentation->proposalNumber($proposal, $this->option('proposal_number_prefix', 'PRO-'), $this->padding()),
            'currency' => (int) $proposal->currency === 0 ? Currency::query()->where('isdefault', 1)->first() : $proposal->currencyRecord,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'safeContent' => $purifier->purify((string) $proposal->content),
        ]);
    }

    public function proposalPdf(Request $request, Proposal $proposal, SalesDocumentPresentation $presentation, LegacyHtmlPurifier $purifier): Response
    {
        $this->authorizeProposal($request, $proposal);
        $this->loadProposalDetails($proposal);
        $prefix = $this->option('proposal_number_prefix', 'PRO-');
        $number = $presentation->proposalNumber($proposal, $prefix, $this->padding());

        return $this->documentPdf($request, 'admin.proposals.pdf', [
            'proposal' => $proposal,
            'presentation' => $presentation,
            'number' => $number,
            'currency' => (int) $proposal->currency === 0 ? Currency::query()->where('isdefault', 1)->first() : $proposal->currencyRecord,
            'company' => $this->companyDetails(),
            'safeContent' => $purifier->purify((string) $proposal->content),
            'removeZeroDecimals' => $this->removeZeroDecimals(),
        ], $number, 'proposal-'.$proposal->getKey());
    }

    public function publicEstimate(
        int $estimateId,
        string $hash,
        SalesDocumentPresentation $presentation
    ): RedirectResponse|Response {
        $contact = null;
        if ($this->option('view_estimate_only_logged_in', '0') === '1' && ! auth('staff')->check()) {
            /** @var Contact|null $contact */
            $contact = auth('client')->user();
            if ($contact === null) {
                return redirect()->guest(route('client.login'));
            }
        }

        $estimate = Estimate::query()->findOrFail($estimateId);
        abort_unless(is_string($estimate->hash) && hash_equals($estimate->hash, $hash), 404);
        if ($contact !== null) {
            abort_unless($contact->active, 403);
            abort_unless((int) $estimate->clientid === (int) $contact->userid, 404);
        }

        $this->loadEstimateDetails($estimate);

        return response()->view('client.sales.show', [
            'kind' => 'estimates',
            'document' => $estimate,
            'presentation' => $presentation,
            'number' => $presentation->estimateNumber($estimate, $this->padding()),
            'currency' => (int) $estimate->currency === 0
                ? Currency::query()->where('isdefault', 1)->first()
                : $estimate->currencyRecord,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'safeContent' => null,
            'publicShare' => true,
        ])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function publicProposal(
        int $proposalId,
        string $hash,
        SalesDocumentPresentation $presentation,
        LegacyHtmlPurifier $purifier
    ): Response {
        $proposal = Proposal::query()->findOrFail($proposalId);
        abort_unless(is_string($proposal->hash) && hash_equals($proposal->hash, $hash), 404);
        $this->loadProposalDetails($proposal);

        return response()->view('client.sales.show', [
            'kind' => 'proposals',
            'document' => $proposal,
            'presentation' => $presentation,
            'number' => $presentation->proposalNumber($proposal, $this->option('proposal_number_prefix', 'PRO-'), $this->padding()),
            'currency' => (int) $proposal->currency === 0
                ? Currency::query()->where('isdefault', 1)->first()
                : $proposal->currencyRecord,
            'removeZeroDecimals' => $this->removeZeroDecimals(),
            'safeContent' => $purifier->purify((string) $proposal->content),
            'publicShare' => true,
        ])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function authorizedContact(Request $request, int $permissionId): Contact
    {
        /** @var Contact $contact */
        $contact = $request->user('client');
        abort_unless($contact->active, 403);
        abort_unless(DB::connection('legacy')->table('contact_permissions')
            ->where('userid', $contact->getKey())->where('permission_id', $permissionId)->exists(), 403);

        return $contact;
    }

    private function authorizeEstimate(Request $request, Estimate $estimate): void
    {
        $contact = $this->authorizedContact($request, 2);
        abort_unless($this->visibleEstimates($contact)->whereKey($estimate->getKey())->exists(), 404);
    }

    private function authorizeProposal(Request $request, Proposal $proposal): void
    {
        $contact = $this->authorizedContact($request, 4);
        abort_unless($this->visibleProposals($contact)->whereKey($proposal->getKey())->exists(), 404);
    }

    private function loadEstimateDetails(Estimate $estimate): void
    {
        $estimate->load([
            'customer:userid,company',
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
        ]);
    }

    private function loadProposalDetails(Proposal $proposal): void
    {
        $proposal->load([
            'currencyRecord:id,name,symbol,decimal_separator,thousand_separator,placement',
            'items' => fn ($query) => $query->with('taxes')->orderBy('item_order')->orderBy('id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function documentPdf(Request $request, string $view, array $data, string $number, string $fallback): Response
    {
        $options = new Options;
        $options->setChroot(resource_path('views'));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $filename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) ?? '', '.-') ?: $fallback;

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function companyDetails(): array
    {
        return LegacyOption::query()->whereIn('name', [
            'invoice_company_name', 'invoice_company_address', 'invoice_company_city',
            'invoice_company_postal_code', 'invoice_company_phonenumber', 'company_vat',
        ])->pluck('value', 'name')->all();
    }

    private function visibleEstimates(Contact $contact): Builder
    {
        return Estimate::query()->where('clientid', $contact->userid)
            ->when($this->hideEstimateDraft(), fn (Builder $query) => $query->where('status', '!=', 1));
    }

    private function visibleProposals(Contact $contact): Builder
    {
        $leadId = DB::connection('legacy')->table('clients')->where('userid', $contact->userid)->value('leadid');

        return Proposal::query()->where(function (Builder $query) use ($contact, $leadId): void {
            $query->where(function (Builder $query) use ($contact): void {
                $query->where('rel_type', 'customer')->where('rel_id', $contact->userid);
            });
            if ($leadId !== null && (int) $leadId > 0) {
                $query->orWhere(function (Builder $query) use ($leadId): void {
                    $query->where('rel_type', 'lead')->where('rel_id', $leadId);
                });
            }
        })->when($this->hideProposalDraft(), fn (Builder $query) => $query->where('status', '!=', 6));
    }

    private function search(Request $request): string
    {
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 422);

        return $search;
    }

    private function hideEstimateDraft(): bool
    {
        return $this->option('exclude_estimate_from_client_area_with_draft_status', '0') === '1';
    }

    private function hideProposalDraft(): bool
    {
        return $this->option('exclude_proposal_from_client_area_with_draft_status', '0') === '1';
    }

    private function padding(): int
    {
        return (int) $this->option('number_padding_prefixes', '4');
    }

    private function removeZeroDecimals(): bool
    {
        return $this->option('remove_decimals_on_zero', '0') === '1';
    }

    private function option(string $name, string $default): string
    {
        return (string) (LegacyOption::query()->where('name', $name)->value('value') ?? $default);
    }
}
