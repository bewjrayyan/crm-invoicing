<x-admin-layout :title="$contact ? 'Edit contact' : 'Add contact'" :heading="$contact ? 'Edit contact' : 'Add contact'" dashboard>
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ route('staff.customers.show', $customer) }}#contacts">← {{ $customer->company ?: 'Customer #'.$customer->getKey() }}</a>
        <section class="mc-widget mc-customer-panel">
            <h2>{{ $contact ? 'Edit contact' : 'Add contact' }}</h2>
            @unless ($writesEnabled)<div class="mc-alert mc-alert-warning">Contact changes are disabled for this database clone.</div>@endunless
            @if ($errors->any())<div class="mc-alert mc-alert-warning" id="validation-errors" tabindex="-1">{{ $errors->first() }}</div>@endif
            <form class="mc-customer-form" method="post" action="{{ $contact ? route('staff.customers.contacts.update', [$customer, $contact]) : route('staff.customers.contacts.store', $customer) }}" autocomplete="off">
                @csrf
                @if ($contact) @method('PUT') @endif
                <div class="mc-customer-form-grid">
                    @foreach (['firstname' => 'First name', 'lastname' => 'Last name', 'title' => 'Position', 'email' => 'Email', 'phonenumber' => 'Phone'] as $field => $label)
                        <div class="mc-form-field">
                            <label for="{{ $field }}">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" maxlength="{{ in_array($field, ['firstname', 'lastname']) ? 300 : ($field === 'title' ? 200 : 100) }}" value="{{ old($field, $contact?->{$field}) }}" @required(in_array($field, ['firstname', 'lastname', 'email']))>
                            @error($field)<small class="text-danger">{{ $message }}</small>@enderror
                        </div>
                    @endforeach
                    <div class="mc-form-field"><label for="direction">Document direction</label><select id="direction" name="direction"><option value="">System default</option><option value="ltr" @selected(old('direction', $contact?->direction) === 'ltr')>LTR</option><option value="rtl" @selected(old('direction', $contact?->direction) === 'rtl')>RTL</option></select>@error('direction')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="password">{{ $contact ? 'New password (leave blank to keep current)' : 'Password' }}</label><input id="password" name="password" type="password" minlength="12" autocomplete="new-password" @required(! $contact)>@error('password')<small class="text-danger">{{ $message }}</small>@enderror</div>
                </div>
                <fieldset class="mc-group-field"><legend>Contact status</legend><div>
                    <label><input type="checkbox" name="active" value="1" @checked(old('active', $contact?->active ?? true))> Active</label>
                    <label><input type="checkbox" name="is_primary" value="1" @checked(old('is_primary', $contact?->is_primary ?? ! $hasPrimary))> Primary contact</label>
                </div></fieldset>
                <fieldset class="mc-group-field"><legend>Customer portal permissions</legend><div>
                    @foreach ($permissionLabels as $id => $label)
                        <label><input type="checkbox" name="permissions[]" value="{{ $id }}" @checked(in_array($id, array_map('intval', old('permissions', $permissions))))> {{ $label }}</label>
                    @endforeach
                </div>@error('permissions.*')<small class="text-danger">{{ $message }}</small>@enderror</fieldset>
                <fieldset class="mc-group-field"><legend>Email notifications</legend><div>
                    @foreach (['invoice_emails' => 'Invoices', 'estimate_emails' => 'Estimates', 'credit_note_emails' => 'Credit notes', 'contract_emails' => 'Contracts', 'task_emails' => 'Tasks', 'project_emails' => 'Projects', 'ticket_emails' => 'Tickets'] as $field => $label)
                        <label><input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $contact?->{$field} ?? $notificationDefaults[$field]))> {{ $label }}</label>
                    @endforeach
                </div></fieldset>
                @if ($contactCustomFields->isNotEmpty())
                    <fieldset class="mc-group-field"><legend>Contact custom fields</legend>
                        <div class="mc-customer-form-grid">
                            @foreach ($contactCustomFields as $field)
                                @php
                                    $key = 'custom_fields.contacts.'.$field->id;
                                    $name = 'custom_fields[contacts]['.$field->id.']';
                                    $raw = $customFieldValues[$field->id] ?? $field->default_value ?? '';
                                    $plain = $customFields->plainText($raw);
                                    $choices = $customFields->options($field);
                                @endphp
                                <div class="mc-form-field">
                                    <label for="contact-field-{{ $field->id }}">{{ $field->name }}@if ($field->required) <span aria-hidden="true">*</span>@endif</label>
                                    @if ($field->type === 'textarea')
                                        <textarea id="contact-field-{{ $field->id }}" name="{{ $name }}" rows="4" @required($field->required)>{{ old($key, $plain) }}</textarea>
                                    @elseif (in_array($field->type, ['select', 'multiselect'], true))
                                        @php($selected = old($key, $field->type === 'multiselect' ? array_map('trim', explode(',', $raw)) : $plain))
                                        <select id="contact-field-{{ $field->id }}" name="{{ $name }}{{ $field->type === 'multiselect' ? '[]' : '' }}" @if($field->type === 'multiselect') multiple @endif @required($field->required)>
                                            @if ($field->type === 'select')<option value="">Not selected</option>@endif
                                            @foreach ($choices as $choice)<option value="{{ $choice }}" @selected($field->type === 'multiselect' ? in_array($choice, (array) $selected, true) : $choice === $selected)>{{ $choice }}</option>@endforeach
                                        </select>
                                    @elseif ($field->type === 'checkbox')
                                        @php($selected = (array) old($key, array_map('trim', array_filter(explode(',', $raw)))))
                                        <div class="mc-group-field"><div>@foreach ($choices as $choice)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>@endforeach</div></div>
                                    @elseif ($field->type === 'link')
                                        @php($link = $customFields->linkValue($raw))
                                        <input id="contact-field-{{ $field->id }}" name="{{ $name }}[url]" type="url" placeholder="https://example.com" maxlength="2000" value="{{ old($key.'.url', $link['url']) }}" @required($field->required)>
                                        <input name="{{ $name }}[title]" type="text" placeholder="Link title" maxlength="255" value="{{ old($key.'.title', $link['title']) }}">
                                    @else
                                        @php($inputType = match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', default => 'text' })
                                        <input id="contact-field-{{ $field->id }}" name="{{ $name }}" type="{{ $inputType }}" value="{{ old($key, $field->type === 'date_picker_time' ? str_replace(' ', 'T', substr($plain, 0, 16)) : $plain) }}" @required($field->required)>
                                    @endif
                                    @error($key)<small class="text-danger">{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <p class="mc-empty">Welcome and set-password emails, profile images, ticket transfer, and module hooks are not yet sent or applied by Laravel. Share a new password through a secure channel.</p>
                <div class="mc-form-actions"><button class="mc-primary-action" type="submit" @disabled(! $writesEnabled)>Save contact</button></div>
            </form>
        </section>
    </div>
</x-admin-layout>
