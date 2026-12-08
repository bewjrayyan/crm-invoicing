<x-admin-layout title="Customers" heading="Customers" description="Search customer accounts and review their contacts and groups.">
    @if (auth('staff')->user()->canPerform('create', 'customers'))
        <a href="{{ route('staff.customers.create') }}" class="mc-primary-action">+ New customer</a>
    @endif
    <section class="rounded-2xl border border-slate-800 bg-slate-900">
        <form method="GET" action="{{ route('staff.customers.index') }}" class="flex gap-2 border-b border-slate-800 p-5">
            <label for="customer-search" class="sr-only">Search customers</label>
            <input id="customer-search" name="q" value="{{ $search }}" placeholder="Company or contact email" class="min-h-11 min-w-0 grow rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
            <button class="rounded-lg border border-slate-700 px-4">Search</button>
        </form>

        <div class="divide-y divide-slate-800">
            @forelse ($customers as $customer)
                @php $primary = $customer->contacts->first(); @endphp
                <article class="grid gap-3 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div class="min-w-0">
                        <a href="{{ route('staff.customers.show', $customer) }}" class="font-semibold text-blue-300 hover:text-blue-200">{{ $customer->company ?: trim(($primary?->firstname ?? '').' '.($primary?->lastname ?? '')) ?: 'Customer #'.$customer->getKey() }}</a>
                        <p class="mt-1 break-all text-sm text-slate-400">#{{ $customer->getKey() }} · {{ $primary?->email ?: 'No primary contact' }}</p>
                    </div>
                    <div class="flex items-center gap-3 text-sm text-slate-400">
                        <span>{{ $customer->contacts_count }} {{ $customer->contacts_count === 1 ? 'contact' : 'contacts' }}</span>
                        <span class="rounded-full px-2 py-1 {{ $customer->active ? 'bg-emerald-400/10 text-emerald-300' : 'bg-slate-700 text-slate-300' }}">{{ $customer->active ? 'Active' : 'Inactive' }}</span>
                    </div>
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No customers found.</p>
            @endforelse
        </div>

        @if ($customers->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $customers->links() }}</div>
        @endif
    </section>
</x-admin-layout>
