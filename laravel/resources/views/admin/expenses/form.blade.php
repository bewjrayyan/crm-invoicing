<x-admin-layout :title="$expense ? 'Edit expense' : 'Add expense'" :heading="$expense ? 'Edit expense' : 'Add expense'" description="One-off expense in the Laravel database clone.">
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ $expense ? route('staff.expenses.show', $expense) : route('staff.expenses.index') }}">← Expenses</a>
        <section class="mc-widget mc-customer-panel">
            <h2>{{ $expense ? 'Edit expense' : 'Add expense' }}</h2>
            @unless ($writesEnabled)<div class="mc-alert mc-alert-warning">Expense record changes are disabled for this database clone.@if ($requiredHidden) An administrator-only required custom field prevents creation by this staff member. @endif</div>@endunless
            @if ($errors->any())<div class="mc-alert mc-alert-warning" id="validation-errors" tabindex="-1">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ $expense ? route('staff.expenses.update', $expense) : route('staff.expenses.store') }}" class="mc-customer-form">
                @csrf
                @if ($expense) @method('PUT') @endif
                <div class="mc-customer-form-grid">
                    <div class="mc-form-field"><label for="expense-category">Category</label><select id="expense-category" name="category" required><option value="">Select category</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((int) old('category', $expense?->category) === (int) $category->id)>{{ $category->name }}</option>@endforeach</select>@error('category')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-date">Date</label><input id="expense-date" name="date" type="date" value="{{ old('date', $expense?->date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required>@error('date')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-amount">Amount (before tax)</label><input id="expense-amount" name="amount" type="number" min="0.01" max="999999999.99" step="0.01" value="{{ old('amount', $expense?->amount) }}" required>@error('amount')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-currency">Currency</label><select id="expense-currency" name="currency" required><option value="">Select currency</option>@foreach ($currencies as $currency)<option value="{{ $currency->id }}" @selected((int) old('currency', $expense?->currency ?? $currencies->firstWhere('isdefault', true)?->id) === (int) $currency->id)>{{ $currency->name }} ({{ $currency->symbol }})</option>@endforeach</select>@error('currency')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-name">Expense name</label><input id="expense-name" name="expense_name" maxlength="500" value="{{ old('expense_name', $expense?->expense_name) }}">@error('expense_name')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-reference">Reference number</label><input id="expense-reference" name="reference_no" maxlength="100" value="{{ old('reference_no', $expense?->reference_no) }}">@error('reference_no')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-tax">Tax 1</label><select id="expense-tax" name="tax"><option value="">No tax</option>@foreach ($taxes as $tax)<option value="{{ $tax->id }}" @selected((int) old('tax', $expense?->tax) === (int) $tax->id)>{{ $tax->name }} ({{ $tax->taxrate }}%)</option>@endforeach</select>@error('tax')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-tax2">Tax 2</label><select id="expense-tax2" name="tax2"><option value="">No second tax</option>@foreach ($taxes as $tax)<option value="{{ $tax->id }}" @selected((int) old('tax2', $expense?->tax2) === (int) $tax->id)>{{ $tax->name }} ({{ $tax->taxrate }}%)</option>@endforeach</select>@error('tax2')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-paymentmode">Payment mode</label><select id="expense-paymentmode" name="paymentmode"><option value="">Not selected</option>
                        @foreach ($paymentModes as $mode)<option value="{{ $mode->id }}" @selected((string) old('paymentmode', $expense?->paymentmode) === (string) $mode->id)>{{ $mode->name }}</option>@endforeach
                        @if ($expense?->paymentmode && ! $paymentModes->contains('id', (int) $expense->paymentmode))<option value="{{ $expense->paymentmode }}" selected>{{ $expense->paymentmode }} (existing)</option>@endif
                    </select>@error('paymentmode')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-customer">Customer</label><select id="expense-customer" name="clientid"><option value="">No customer</option>@foreach ($customers as $customer)<option value="{{ $customer->userid }}" @selected((int) old('clientid', $expense?->clientid) === (int) $customer->userid)>{{ $customer->company }} (#{{ $customer->userid }})</option>@endforeach</select>@error('clientid')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="expense-project">Project (must belong to customer)</label><select id="expense-project" name="project_id"><option value="">No project</option>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected((int) old('project_id', $expense?->project_id) === (int) $project->id)>{{ $project->name }} (#{{ $project->id }}, customer #{{ $project->clientid }})</option>@endforeach</select>@error('project_id')<small class="text-danger">{{ $message }}</small>@enderror</div>
                </div>
                <div class="mc-form-field"><label for="expense-note">Note</label><textarea id="expense-note" name="note" rows="4">{{ old('note', $expense ? html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", (string) $expense->note)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '') }}</textarea>@error('note')<small class="text-danger">{{ $message }}</small>@enderror</div>
                <fieldset class="mc-group-field"><legend>Billing</legend><label><input type="checkbox" name="billable" value="1" @checked(old('billable', $expense?->billable))> Billable to the selected customer</label>@error('billable')<small class="text-danger">{{ $message }}</small>@enderror</fieldset>
                @if ($fields->isNotEmpty())
                    <fieldset class="mc-group-field"><legend>Expense custom fields</legend><div class="mc-customer-form-grid">
                        @foreach ($fields as $field)
                            @php
                                $key = 'custom_fields.expenses.'.$field->id;
                                $name = 'custom_fields[expenses]['.$field->id.']';
                                $raw = $fieldValues[$field->id] ?? $field->default_value ?? '';
                                $plain = $customFields->plainText($raw);
                                $choices = $customFields->options($field);
                            @endphp
                            <div class="mc-form-field"><label for="expense-field-{{ $field->id }}">{{ $field->name }}@if ($field->required) * @endif</label>
                                @if ($field->type === 'textarea')
                                    <textarea id="expense-field-{{ $field->id }}" name="{{ $name }}" rows="4" @required($field->required)>{{ old($key, $plain) }}</textarea>
                                @elseif (in_array($field->type, ['select', 'multiselect'], true))
                                    @php($selected = old($key, $field->type === 'multiselect' ? array_map('trim', explode(',', $raw)) : $plain))
                                    <select id="expense-field-{{ $field->id }}" name="{{ $name }}{{ $field->type === 'multiselect' ? '[]' : '' }}" @if ($field->type === 'multiselect') multiple @endif @required($field->required)>@if ($field->type === 'select')<option value="">Not selected</option>@endif @foreach ($choices as $choice)<option value="{{ $choice }}" @selected($field->type === 'multiselect' ? in_array($choice, (array) $selected, true) : $choice === $selected)>{{ $choice }}</option>@endforeach</select>
                                @elseif ($field->type === 'checkbox')
                                    @php($selected = (array) old($key, array_map('trim', array_filter(explode(',', $raw)))))
                                    <div class="mc-group-field"><div>@foreach ($choices as $choice)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>@endforeach</div></div>
                                @elseif ($field->type === 'link')
                                    @php($link = $customFields->linkValue($raw))
                                    <input id="expense-field-{{ $field->id }}" name="{{ $name }}[url]" type="url" maxlength="2000" value="{{ old($key.'.url', $link['url']) }}" @required($field->required)><input name="{{ $name }}[title]" maxlength="255" value="{{ old($key.'.title', $link['title']) }}" placeholder="Link title">
                                @else
                                    @php($inputType = match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', default => 'text' })
                                    <input id="expense-field-{{ $field->id }}" name="{{ $name }}" type="{{ $inputType }}" value="{{ old($key, $field->type === 'date_picker_time' ? str_replace(' ', 'T', substr($plain, 0, 16)) : $plain) }}" @required($field->required)>
                                @endif
                                @error($key)<small class="text-danger">{{ $message }}</small>@enderror
                            </div>
                        @endforeach
                    </div></fieldset>
                @endif
                <p class="mc-empty">Recurring scheduling, project activity, receipt upload in this form and module hooks are not yet handled by this action. Receipts can be uploaded on the expense detail page.</p>
                <div class="mc-form-actions"><button class="mc-primary-action" type="submit" @disabled(! $writesEnabled)>Save expense</button></div>
            </form>
        </section>
    </div>
</x-admin-layout>
