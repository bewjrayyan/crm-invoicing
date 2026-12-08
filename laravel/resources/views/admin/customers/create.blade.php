<x-admin-layout title="New customer" heading="New customer" description="Create a customer in the Laravel-owned database clone.">
    <a class="mc-customer-back" href="{{ route('staff.customers.index') }}">← Customers</a>
    @if ($writesEnabled)
        <section class="mc-widget mc-customer-panel"><h2>Customer profile</h2>@include('admin.customers.partials.profile-form')</section>
    @else
        <div class="mc-alert mc-alert-warning">Customer writes are disabled until the Laravel write cutover is enabled.</div>
    @endif
</x-admin-layout>
