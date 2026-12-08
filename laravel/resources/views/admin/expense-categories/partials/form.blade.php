@php
    $category ??= null;
    $input = 'min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30';
@endphp
<form method="POST" action="{{ route('staff.expense-categories.manage') }}" class="grid gap-4">
    @csrf
    @if ($category)<input type="hidden" name="id" value="{{ $category->getKey() }}">@endif
    <label class="grid gap-1 text-sm font-medium text-slate-200">
        Name
        <input name="name" value="{{ $category?->name }}" required maxlength="300" class="{{ $input }}">
    </label>
    <label class="grid gap-1 text-sm font-medium text-slate-200">
        Description
        <textarea name="description" rows="4" maxlength="65535" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30">{{ $category?->descriptionForEditing() }}</textarea>
    </label>
    <button class="min-h-11 cursor-pointer justify-self-start rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">
        {{ $category ? 'Save changes' : 'Add category' }}
    </button>
</form>
