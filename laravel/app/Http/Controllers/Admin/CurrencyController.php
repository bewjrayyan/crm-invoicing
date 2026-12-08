<?php

namespace App\Http\Controllers\Admin;

use App\Application\ReferenceData\DeleteCurrency;
use App\Application\ReferenceData\ManageCurrency;
use App\Application\ReferenceData\MutationResult;
use App\Application\ReferenceData\SetBaseCurrency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageCurrencyRequest;
use App\Models\Currency;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CurrencyController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $currencies = Currency::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('symbol', 'like', '%'.$search.'%'),
            ))
            ->orderByDesc('isdefault')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.currencies.index', [
            'currencies' => $currencies,
            'search' => $search,
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function manage(
        ManageCurrencyRequest $request,
        ManageCurrency $manageCurrency,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $currencyId = $request->integer('currencyid');
        $currency = $currencyId > 0 ? Currency::query()->findOrFail($currencyId) : null;
        $result = $manageCurrency->handle(
            $request->safe()->only([
                'name',
                'symbol',
                'decimal_separator',
                'thousand_separator',
                'placement',
            ]),
            $staff,
            $currency,
        );

        return to_route('staff.currencies.index')->with(
            'status',
            $result === MutationResult::Created ? 'Currency added successfully.' : 'Currency updated successfully.',
        );
    }

    public function makeBase(Currency $currency, SetBaseCurrency $setBaseCurrency): RedirectResponse
    {
        $result = $setBaseCurrency->handle($currency);

        return match ($result) {
            MutationResult::Updated => to_route('staff.currencies.index')->with('status', 'Base currency updated.'),
            MutationResult::TransactionsExist => to_route('staff.currencies.index')->withErrors([
                'currency' => 'The base currency cannot be changed after transactions use it.',
            ]),
            default => to_route('staff.currencies.index'),
        };
    }

    public function destroy(
        Request $request,
        Currency $currency,
        DeleteCurrency $deleteCurrency,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $result = $deleteCurrency->handle($currency, $staff);

        return match ($result) {
            MutationResult::Deleted => to_route('staff.currencies.index')->with('status', 'Currency deleted.'),
            MutationResult::Referenced => to_route('staff.currencies.index')->withErrors([
                'currency' => 'This currency is referenced by another record and cannot be deleted.',
            ]),
            MutationResult::DefaultCurrency => to_route('staff.currencies.index')->withErrors([
                'currency' => 'The base currency cannot be deleted.',
            ]),
            default => to_route('staff.currencies.index'),
        };
    }

    public function symbol(Currency $currency): JsonResponse
    {
        return response()->json(['symbol' => $currency->symbol]);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled')
            && ! config('legacy.database.read_only');
    }
}
