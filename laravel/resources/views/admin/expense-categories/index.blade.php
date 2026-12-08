<x-admin-layout title="Expense categories" heading="Expense categories" description="Organize expenses without changing existing financial records.">
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Expense categories are read-only until their Laravel write cutover is enabled.</div>
    @endunless

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-expense-category-title">
            <h2 id="new-expense-category-title" class="text-lg font-semibold text-white">Add category</h2>
            <div class="mt-5 max-w-3xl">@include('admin.expense-categories.partials.form')</div>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="expense-category-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div><h2 id="expense-category-list-title" class="text-lg font-semibold text-white">Category list</h2><p class="mt-1 text-sm text-slate-400">{{ $categories->total() }} categories</p></div>
            <form method="GET" action="{{ route('staff.expense-categories.index') }}" class="flex gap-2">
                <label for="expense-category-search" class="sr-only">Search categories</label>
                <input id="expense-category-search" name="q" value="{{ $search }}" placeholder="Search name" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none sm:w-64">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 hover:bg-slate-800">Search</button>
            </form>
        </div>
        <div class="divide-y divide-slate-800">
            @forelse ($categories as $category)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                    <div class="min-w-0">
                        <h3 class="break-words font-semibold text-white">{{ $category->name }}</h3>
                        @if ($category->description)<p class="mt-2 whitespace-pre-line break-words text-sm text-slate-300">{{ $category->descriptionForEditing() }}</p>@endif
                        <p class="mt-2 text-xs text-slate-400">{{ $expenseCounts->get($category->getKey(), 0) }} linked expenses</p>
                    </div>
                    @if ($writesEnabled)
                        <div class="flex flex-wrap justify-end gap-2">
                            <details class="w-full sm:w-auto">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 hover:bg-slate-800">Edit</summary>
                                <div class="mt-3 rounded-xl border border-slate-700 bg-slate-950 p-4 sm:w-[34rem]">@include('admin.expense-categories.partials.form', ['category' => $category])</div>
                            </details>
                            <form method="POST" action="{{ route('staff.expense-categories.destroy', $category) }}" data-confirm="Delete {{ $category->name }}? This cannot be undone.">
                                @csrf @method('DELETE')
                                <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 hover:bg-red-400/10">Delete</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No expense categories found.</p>
            @endforelse
        </div>
        @if ($categories->hasPages())<div class="border-t border-slate-800 p-5">{{ $categories->links() }}</div>@endif
    </section>
</x-admin-layout>
