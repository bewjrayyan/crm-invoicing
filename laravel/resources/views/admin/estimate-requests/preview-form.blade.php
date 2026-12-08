<x-admin-layout title="Estimate Request Form Preview" heading="{{ $form->name }}" description="Administrator-only preview of the saved form fields.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.forms.show', $form) }}">← Edit form</a>
    <section class="mc-widget mc-customer-panel" aria-labelledby="estimate-preview-title">
        <h2 id="estimate-preview-title">Form preview</h2>
        <div class="mc-alert mc-alert-warning" role="status">Validation test only. No request is saved or sent. Public intake is disabled until mail, CAPTCHA, uploads and module hooks are migrated.</div>
        @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert" tabindex="-1" id="estimate-preview-errors"><strong>Check the sample values:</strong> {{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('staff.estimate-requests.forms.preview.validate', $form) }}" class="mc-customer-form">
            @csrf
            <div class="mc-customer-form-grid">
                @forelse ($fields as $index => $field)
                    @if ($field['type'] === 'header')
                        <h3>{{ $field['label'] }}</h3>
                    @elseif ($field['type'] === 'paragraph')
                        <p>{{ $field['label'] }}</p>
                    @elseif (in_array($field['type'], ['select', 'checkbox-group', 'radio-group']))
                        <fieldset class="mc-form-field">
                            <legend>{{ $field['label'] }}{{ $field['required'] ? ' (required)' : '' }}</legend>
                            @if ($field['type'] === 'select')
                                <select name="{{ $field['name'] }}" aria-label="{{ $field['label'] }}"><option value="">Choose an option</option>@foreach ($field['choices'] as $choice)<option value="{{ $choice['value'] }}" @selected(old($field['name']) == $choice['value'])>{{ $choice['label'] }}</option>@endforeach</select>
                            @else
                                @foreach ($field['choices'] as $choice)
                                    <label><input type="{{ $field['type'] === 'radio-group' ? 'radio' : 'checkbox' }}" name="{{ $field['name'] }}{{ $field['type'] === 'checkbox-group' ? '[]' : '' }}" value="{{ $choice['value'] }}" @checked(in_array($choice['value'], (array) old($field['name'], [])))> {{ $choice['label'] }}</label>
                                @endforeach
                            @endif
                            @error($field['name'])<small role="alert">{{ $message }}</small>@enderror
                        </fieldset>
                    @elseif ($field['type'] === 'textarea')
                        <div class="mc-form-field"><label for="estimate-preview-{{ $index }}">{{ $field['label'] }}{{ $field['required'] ? ' (required)' : '' }}</label><textarea id="estimate-preview-{{ $index }}" name="{{ $field['name'] }}" placeholder="{{ $field['placeholder'] }}" rows="4">{{ is_scalar(old($field['name'])) ? old($field['name']) : '' }}</textarea>@error($field['name'])<small role="alert">{{ $message }}</small>@enderror</div>
                    @elseif ($field['type'] === 'file')
                        <div class="mc-form-field"><label for="estimate-preview-{{ $index }}">{{ $field['label'] }}{{ $field['required'] ? ' (required)' : '' }}</label><input id="estimate-preview-{{ $index }}" type="file" disabled></div>
                    @elseif (in_array($field['type'], ['text', 'email', 'number', 'date', 'datetime-local']))
                        <div class="mc-form-field"><label for="estimate-preview-{{ $index }}">{{ $field['label'] }}{{ $field['required'] ? ' (required)' : '' }}</label><input id="estimate-preview-{{ $index }}" name="{{ $field['name'] }}" type="{{ $field['input_type'] }}" placeholder="{{ $field['placeholder'] }}" value="{{ is_scalar(old($field['name'])) ? old($field['name']) : '' }}">@error($field['name'])<small role="alert">{{ $message }}</small>@enderror</div>
                    @else
                        <p class="mc-empty">{{ $field['label'] }} — this legacy field type needs a custom renderer.</p>
                    @endif
                @empty
                    <p class="mc-empty">No saved form fields.</p>
                @endforelse
            </div>
            <div class="mc-form-actions"><button class="mc-primary-action" type="submit">Test validation</button></div>
        </form>
    </section>
</x-admin-layout>
