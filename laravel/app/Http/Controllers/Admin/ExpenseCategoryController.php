<?php

namespace App\Http\Controllers\Admin;

use App\Application\Expenses\DeleteExpenseCategory;
use App\Application\Expenses\ManageExpenseCategory;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExpenseCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $categories = ExpenseCategory::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();
        $expenseCounts = DB::connection('legacy')->table('expenses')
            ->whereIn('category', $categories->getCollection()->modelKeys())
            ->selectRaw('category, COUNT(*) AS aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category');

        return view('admin.expense-categories.index', [
            'categories' => $categories,
            'expenseCounts' => $expenseCounts,
            'search' => $search,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled')
                && ! config('legacy.database.read_only'),
        ]);
    }

    public function manage(
        ManageExpenseCategoryRequest $request,
        ManageExpenseCategory $manage,
    ): RedirectResponse|JsonResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $id = $request->integer('id');
        $category = $id > 0 ? ExpenseCategory::query()->findOrFail($id) : null;
        [$result, $category] = $manage->handle($request->validated(), $staff, $category);
        $message = $result === MutationResult::Created
            ? 'Expense category added successfully.'
            : 'Expense category updated successfully.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'id' => $category->getKey(),
                'name' => $category->name,
            ]);
        }

        return to_route('staff.expense-categories.index')->with('status', $message);
    }

    public function destroy(
        Request $request,
        ExpenseCategory $expenseCategory,
        DeleteExpenseCategory $delete,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        if ($delete->handle($expenseCategory, $staff) === MutationResult::Referenced) {
            return to_route('staff.expense-categories.index')->withErrors([
                'expense_category' => 'This category is referenced by an expense and cannot be deleted.',
            ]);
        }

        return to_route('staff.expense-categories.index')->with('status', 'Expense category deleted.');
    }
}
