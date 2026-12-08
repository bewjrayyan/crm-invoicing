<x-admin-layout title="Estimate Request Forms" heading="Estimate Request Forms" description="Forms configured to collect quote requests.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.index') }}">← Estimate Requests</a>
    @if ($writesEnabled)<a class="mc-primary-action" href="{{ route('staff.estimate-requests.forms.create') }}">Create new form</a>@endif
    <section class="mc-widget mc-customer-panel">
        <h2>Forms</h2>
        <div class="mc-project-list">
            @forelse ($forms as $form)
                <article class="mc-project-item mc-lead-item">
                    <a href="{{ route('staff.estimate-requests.forms.show', $form) }}">{{ $form->name }}</a>
                    <span>{{ (int) ($counts[$form->id] ?? 0) }} request(s)</span>
                    <span>Default status: {{ $statuses[$form->status] ?? 'Unavailable' }}</span>
                    <span>{{ $form->dateadded ?: '—' }}</span>
                </article>
            @empty
                <p class="mc-empty mc-directory-empty">No estimate request forms found.</p>
            @endforelse
        </div>
        @if ($forms->hasPages())<div class="mc-pagination">{{ $forms->links() }}</div>@endif
    </section>
</x-admin-layout>
