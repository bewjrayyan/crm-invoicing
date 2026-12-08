<x-admin-layout title="Estimate Request Form" heading="{{ $form->name }}" description="Configured quote form fields and submission settings.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.forms.index') }}">← Estimate Request Forms</a>
    <a class="mc-primary-action" href="{{ route('staff.estimate-requests.forms.preview', $form) }}">Preview form</a>
    <section class="mc-widget mc-customer-panel">
        <h2>Form settings</h2>
        <div class="mc-customer-records">
            <div class="mc-customer-field"><span>Requests</span><span>{{ $count }}</span></div>
            <div class="mc-customer-field"><span>Default status</span><span>{{ $defaultStatus?->name ?: '—' }}</span></div>
            <div class="mc-customer-field"><span>Responsible staff IDs</span><span>{{ $form->responsible ?: '—' }}</span></div>
            <div class="mc-customer-field"><span>CAPTCHA</span><span>{{ (int) $form->recaptcha === 1 ? 'Enabled' : 'Disabled' }}</span></div>
            <div class="mc-customer-field"><span>Staff notification</span><span>{{ (int) $form->notify_request_submitted === 1 ? 'Enabled' : 'Disabled' }}</span></div>
            <div class="mc-customer-field"><span>Success action</span><span>{{ (int) $form->submit_action === 1 ? 'Redirect' : 'Show message' }}</span></div>
            <div class="mc-customer-field"><span>Language</span><span>{{ $form->language ?: 'Default' }}</span></div>
            <div class="mc-customer-field"><span>Created</span><span>{{ $form->dateadded ?: '—' }}</span></div>
        </div>
    </section>
    <section class="mc-widget mc-customer-panel">
        <h2>Fields</h2>
        <div class="mc-estimate-fields">
            @forelse ($fields as $field)
                <article class="mc-estimate-field">
                    <div class="mc-estimate-field-heading"><strong>{{ $field['label'] ?: 'Untitled field' }}</strong><span>{{ $field['name'] ?: 'Display only' }} · {{ $field['type'] ?: 'unknown' }}{{ $field['required'] ? ' · Required' : '' }}</span></div>
                    @if ($writesEnabled)
                        <form method="POST" action="{{ route('staff.estimate-requests.forms.fields.update', $form) }}" class="mc-customer-form">
                            @csrf <input type="hidden" name="action" value="update"><input type="hidden" name="index" value="{{ $field['index'] }}">
                            <div class="mc-customer-form-grid">
                                <div class="mc-form-field"><label for="estimate-field-label-{{ $field['index'] }}">Label</label><input id="estimate-field-label-{{ $field['index'] }}" name="label" value="{{ $field['label'] }}" maxlength="191" required></div>
                                @if ($field['name'])<div class="mc-form-field"><label for="estimate-field-placeholder-{{ $field['index'] }}">Placeholder</label><input id="estimate-field-placeholder-{{ $field['index'] }}" name="placeholder" value="{{ $field['placeholder'] }}" maxlength="191"></div>@endif
                                @if (in_array($field['type'], ['select', 'checkbox-group', 'radio-group']))<div class="mc-form-field"><label for="estimate-field-options-{{ $field['index'] }}">Options · one value|label per line</label><textarea id="estimate-field-options-{{ $field['index'] }}" name="option_lines" rows="4">{{ $field['options'] }}</textarea></div>@endif
                                @if ($field['name'] && $field['name'] !== 'email')<div class="mc-form-field"><label><input type="checkbox" name="required" value="1" @checked($field['required'])> Required</label></div>@endif
                            </div>
                            <div class="mc-form-actions"><button class="mc-primary-action" type="submit">Save field</button></div>
                        </form>
                        <div class="mc-estimate-field-actions">
                            @foreach (['up' => 'Move up', 'down' => 'Move down', 'delete' => 'Remove'] as $action => $label)
                                @if (! ($action === 'delete' && $field['name'] === 'email'))
                                    <form method="POST" action="{{ route('staff.estimate-requests.forms.fields.update', $form) }}" @if ($action === 'delete') data-confirm="Remove this field?" @endif>@csrf
                                        <input type="hidden" name="action" value="{{ $action }}"><input type="hidden" name="index" value="{{ $field['index'] }}">
                                        <button type="submit" class="mc-customer-back">{{ $label }}</button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <p class="mc-empty">No saved form fields.</p>
            @endforelse
        </div>
    </section>
    @if ($writesEnabled)
        <section class="mc-widget mc-customer-panel"><h2>Add field</h2>
            <form method="POST" action="{{ route('staff.estimate-requests.forms.fields.update', $form) }}" class="mc-customer-form">@csrf
                <input type="hidden" name="action" value="add">
                <div class="mc-customer-form-grid">
                    <div class="mc-form-field"><label for="new-estimate-field-type">Type</label><select id="new-estimate-field-type" name="type" required>
                        @foreach (['text' => 'Text', 'number' => 'Number', 'textarea' => 'Long text', 'date' => 'Date', 'datetime-local' => 'Date and time', 'select' => 'Select', 'checkbox-group' => 'Checkboxes', 'radio-group' => 'Radio buttons', 'file' => 'File', 'header' => 'Heading', 'paragraph' => 'Paragraph', 'email' => 'Email'] as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach
                    </select></div>
                    <div class="mc-form-field"><label for="new-estimate-field-label">Label</label><input id="new-estimate-field-label" name="label" maxlength="191" required></div>
                    <div class="mc-form-field"><label for="new-estimate-field-name">Field key (optional; generated if blank)</label><input id="new-estimate-field-name" name="name" maxlength="100" pattern="[A-Za-z][A-Za-z0-9_-]*"></div>
                    <div class="mc-form-field"><label for="new-estimate-field-placeholder">Placeholder</label><input id="new-estimate-field-placeholder" name="placeholder" maxlength="191"></div>
                    <div class="mc-form-field"><label for="new-estimate-field-options">Choice options · one value|label per line</label><textarea id="new-estimate-field-options" name="option_lines" rows="4"></textarea></div>
                    <div class="mc-form-field"><label><input type="checkbox" name="required" value="1"> Required</label></div>
                </div>
                <p class="mc-empty">Options are required only for select, checkbox and radio fields. Email and file keys are fixed for compatibility.</p>
                <div class="mc-form-actions"><button class="mc-primary-action" type="submit">Add field</button></div>
            </form>
        </section>
        <section class="mc-widget mc-customer-panel"><h2>Edit form settings</h2>
            @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert" tabindex="-1" id="estimate-request-form-errors"><strong>Check form settings:</strong> {{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('staff.estimate-requests.forms.update', $form) }}" class="mc-customer-form">
                @csrf @method('PUT')
                <div class="mc-customer-form-grid">
                    <div class="mc-form-field"><label for="request-form-name">Name</label><input id="request-form-name" name="name" maxlength="191" value="{{ old('name', $form->name) }}" required>@error('name')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-status">Default status</label><select id="request-form-status" name="status" required>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected(old('status', $form->status) == $status->id)>{{ $status->name }}</option>@endforeach</select>@error('status')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-responsible">Responsible staff</label><select id="request-form-responsible" name="responsible"><option value="">Unassigned</option>@foreach ($staffMembers as $member)<option value="{{ $member->staffid }}" @selected(old('responsible', $form->responsible) == $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select>@error('responsible')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-language">Language</label><input id="request-form-language" name="language" maxlength="100" value="{{ old('language', $form->language) }}">@error('language')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-recaptcha">CAPTCHA</label><select id="request-form-recaptcha" name="recaptcha"><option value="0" @selected(old('recaptcha', $form->recaptcha) == 0)>Disabled</option><option value="1" @selected(old('recaptcha', $form->recaptcha) == 1)>Enabled</option></select>@error('recaptcha')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-button">Submit button text</label><input id="request-form-button" name="submit_btn_name" maxlength="100" value="{{ old('submit_btn_name', $form->submit_btn_name ?: 'Submit') }}" required>@error('submit_btn_name')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-button-bg">Button background</label><input id="request-form-button-bg" name="submit_btn_bg_color" type="color" value="{{ old('submit_btn_bg_color', $form->submit_btn_bg_color ?: '#84c529') }}"></div>
                    <div class="mc-form-field"><label for="request-form-button-text">Button text color</label><input id="request-form-button-text" name="submit_btn_text_color" type="color" value="{{ old('submit_btn_text_color', $form->submit_btn_text_color ?: '#ffffff') }}"></div>
                    <div class="mc-form-field"><label for="request-form-action">After submission</label><select id="request-form-action" name="submit_action"><option value="0" @selected(old('submit_action', $form->submit_action) == 0)>Show success message</option><option value="1" @selected(old('submit_action', $form->submit_action) == 1)>Redirect to URL</option></select></div>
                    <div class="mc-form-field"><label for="request-form-redirect">Redirect URL (required for redirect)</label><input id="request-form-redirect" name="submit_redirect_url" type="url" maxlength="2000" value="{{ old('submit_redirect_url', $form->submit_redirect_url) }}">@error('submit_redirect_url')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-message">Success message</label><textarea id="request-form-message" name="success_submit_msg" rows="4" maxlength="10000">{{ old('success_submit_msg', $successMessage) }}</textarea></div>
                    <div class="mc-form-field"><label for="request-form-notify">Staff notification</label><select id="request-form-notify" name="notify_request_submitted"><option value="0" @selected(old('notify_request_submitted', $form->notify_request_submitted) == 0)>Disabled</option><option value="1" @selected(old('notify_request_submitted', $form->notify_request_submitted) == 1)>Enabled</option></select></div>
                    <div class="mc-form-field"><label for="request-form-notify-type">Notify</label><select id="request-form-notify-type" name="notify_type"><option value="">None</option>@foreach (['assigned' => 'Responsible staff', 'specific_staff' => 'Selected staff', 'roles' => 'Selected roles'] as $type => $label)<option value="{{ $type }}" @selected(old('notify_type', $form->notify_type) === $type)>{{ $label }}</option>@endforeach</select>@error('notify_type')<small role="alert">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="request-form-notify-staff">Selected staff</label><select id="request-form-notify-staff" name="notify_ids_staff[]" multiple size="5">@foreach ($staffMembers as $member)<option value="{{ $member->staffid }}" @selected(in_array($member->staffid, old('notify_ids_staff', $form->notify_type === 'specific_staff' ? $notifyIds : [])))>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select></div>
                    <div class="mc-form-field"><label for="request-form-notify-roles">Selected roles</label><select id="request-form-notify-roles" name="notify_ids_roles[]" multiple size="5">@foreach ($roles as $role)<option value="{{ $role->roleid }}" @selected(in_array($role->roleid, old('notify_ids_roles', $form->notify_type === 'roles' ? $notifyIds : [])))>{{ $role->name }}</option>@endforeach</select>@error('notify_ids')<small role="alert">{{ $message }}</small>@enderror</div>
                </div>
                <p class="mc-empty">These settings are saved only on the Laravel clone. Public submissions remain disabled.</p>
                <div class="mc-form-actions"><button class="mc-primary-action" type="submit">Save form settings</button></div>
            </form>
        </section>
    @else
        <p class="mc-empty">Public submission and form editing remain disabled until notification, upload, and hook parity is complete.</p>
    @endif
    @if ($writesEnabled)
        <section class="mc-widget mc-customer-panel"><h2>Delete form</h2>
            <p>Historical requests will remain but their form association will be cleared, matching the legacy deletion behavior.</p>
            <form method="POST" action="{{ route('staff.estimate-requests.forms.destroy', $form) }}" class="mc-customer-form" data-confirm="Delete this estimate request form?">
                @csrf @method('DELETE')
                <div class="mc-form-field"><label for="confirm-request-form-name">Type the exact form name to confirm</label><input id="confirm-request-form-name" name="confirm_form_name" required autocomplete="off"></div>
                @error('confirm_form_name')<small role="alert">{{ $message }}</small>@enderror
                <button type="submit" class="mc-ticket-delete">Delete form</button>
            </form>
        </section>
    @endif
</x-admin-layout>
