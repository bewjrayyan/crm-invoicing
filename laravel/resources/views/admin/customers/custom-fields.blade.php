<x-admin-layout title="Customer custom fields" heading="Customer custom fields" dashboard>
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ route('staff.customers.show', $customer) }}#custom-fields">← {{ $customer->company ?: 'Customer #'.$customer->getKey() }}</a>
        <section class="mc-widget mc-customer-panel">
            <h2>Custom fields</h2>
            @unless ($writesEnabled)<div class="mc-alert mc-alert-warning">Custom-field changes are disabled for this database clone.</div>@endunless
            @if ($errors->any())<div class="mc-alert mc-alert-warning" id="validation-errors" tabindex="-1">{{ $errors->first() }}</div>@endif
            <form class="mc-customer-form" method="post" action="{{ route('staff.customers.custom-fields.update', $customer) }}">
                @csrf @method('PUT')
                <div class="mc-customer-form-grid">
                    @forelse ($fields as $field)
                        @php
                            $key = 'custom_fields.customers.'.$field->id;
                            $name = 'custom_fields[customers]['.$field->id.']';
                            $raw = $values[$field->id] ?? $field->default_value ?? '';
                            $plain = $customFields->plainText($raw);
                            $choices = $customFields->options($field);
                        @endphp
                        <div class="mc-form-field">
                            <label for="customer-field-{{ $field->id }}">{{ $field->name }}@if ($field->required) <span aria-hidden="true">*</span>@endif</label>
                            @if ($field->type === 'textarea')
                                <textarea id="customer-field-{{ $field->id }}" name="{{ $name }}" rows="4" @required($field->required)>{{ old($key, $plain) }}</textarea>
                            @elseif (in_array($field->type, ['select', 'multiselect'], true))
                                @php($selected = old($key, $field->type === 'multiselect' ? array_map('trim', explode(',', $raw)) : $plain))
                                <select id="customer-field-{{ $field->id }}" name="{{ $name }}{{ $field->type === 'multiselect' ? '[]' : '' }}" @if($field->type === 'multiselect') multiple @endif @required($field->required)>
                                    @if ($field->type === 'select')<option value="">Not selected</option>@endif
                                    @foreach ($choices as $choice)<option value="{{ $choice }}" @selected($field->type === 'multiselect' ? in_array($choice, (array) $selected, true) : $choice === $selected)>{{ $choice }}</option>@endforeach
                                </select>
                            @elseif ($field->type === 'checkbox')
                                @php($selected = (array) old($key, array_map('trim', array_filter(explode(',', $raw)))))
                                <div class="mc-group-field"><div>@foreach ($choices as $choice)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>@endforeach</div></div>
                            @elseif ($field->type === 'link')
                                @php($link = $customFields->linkValue($raw))
                                <input id="customer-field-{{ $field->id }}" name="{{ $name }}[url]" type="url" placeholder="https://example.com" maxlength="2000" value="{{ old($key.'.url', $link['url']) }}" @required($field->required)>
                                <input name="{{ $name }}[title]" type="text" placeholder="Link title" maxlength="255" value="{{ old($key.'.title', $link['title']) }}">
                            @else
                                @php($inputType = match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', 'colorpicker' => 'text', default => 'text' })
                                <input id="customer-field-{{ $field->id }}" name="{{ $name }}" type="{{ $inputType }}" value="{{ old($key, $field->type === 'date_picker_time' ? str_replace(' ', 'T', substr($plain, 0, 16)) : $plain) }}" @required($field->required)>
                            @endif
                            @error($key)<small class="text-danger">{{ $message }}</small>@enderror
                        </div>
                    @empty
                        <p class="mc-empty">No active customer custom fields configured.</p>
                    @endforelse
                </div>
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action" @disabled(! $writesEnabled || $fields->isEmpty())>Save custom fields</button></div>
            </form>
        </section>
    </div>
</x-admin-layout>
