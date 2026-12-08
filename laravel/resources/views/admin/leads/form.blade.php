<x-admin-layout :title="$lead ? 'Edit lead' : 'Add lead'" :heading="$lead ? 'Edit lead' : 'Add lead'" description="Lead details in the Laravel database clone.">
    <div class="mc-customer-page">
        <a class="mc-customer-back" href="{{ $lead ? route('staff.leads.show', $lead) : route('staff.leads.index') }}">← Leads</a>
        <section class="mc-widget mc-customer-panel">
            <h2>{{ $lead ? 'Edit lead' : 'Add lead' }}</h2>
            @unless ($writesEnabled)<div class="mc-alert mc-alert-warning">Lead record changes are disabled for this database clone.@if ($requiredCustomFields) This lead requires administrator-only custom fields. @endif</div>@endunless
            @if ($errors->any())<div class="mc-alert mc-alert-warning" id="validation-errors" tabindex="-1">{{ $errors->first() }}</div>@endif
            <form class="mc-customer-form" method="post" action="{{ $lead ? route('staff.leads.update', $lead) : route('staff.leads.store') }}">
                @csrf
                @if ($lead) @method('PUT') @endif
                <div class="mc-customer-form-grid">
                    @foreach (['name' => 'Name', 'title' => 'Title', 'company' => 'Company', 'email' => 'Email', 'phonenumber' => 'Phone', 'website' => 'Website', 'lead_value' => 'Lead value'] as $field => $label)
                        <div class="mc-form-field"><label for="lead-{{ $field }}">{{ $label }}</label><input id="lead-{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : ($field === 'lead_value' ? 'number' : ($field === 'website' ? 'url' : 'text')) }}" @if ($field === 'lead_value') min="0" step="0.01" @endif value="{{ old($field, $lead?->{$field}) }}" @required($field === 'name')>@error($field)<small class="text-danger">{{ $message }}</small>@enderror</div>
                    @endforeach
                    <div class="mc-form-field"><label for="lead-status">Status</label><select id="lead-status" name="status" required>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected((int) old('status', $lead?->status ?? $statuses->first()?->id) === (int) $status->id)>{{ $status->name }}</option>@endforeach</select>@error('status')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="lead-source">Source</label><select id="lead-source" name="source" required>@foreach ($sources as $source)<option value="{{ $source->id }}" @selected((int) old('source', $lead?->source ?? $sources->first()?->id) === (int) $source->id)>{{ $source->name }}</option>@endforeach</select>@error('source')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="lead-assigned">Assigned staff</label><select id="lead-assigned" name="assigned"><option value="">Unassigned</option>@foreach ($members as $member)<option value="{{ $member->staffid }}" @selected((int) old('assigned', $lead?->assigned) === (int) $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select>@error('assigned')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    <div class="mc-form-field"><label for="lead-country">Country</label><select id="lead-country" name="country"><option value="">Not selected</option>@foreach ($countries as $country)<option value="{{ $country->country_id }}" @selected((int) old('country', $lead?->country) === (int) $country->country_id)>{{ $country->short_name }}</option>@endforeach</select>@error('country')<small class="text-danger">{{ $message }}</small>@enderror</div>
                    @foreach (['city' => 'City', 'state' => 'State', 'zip' => 'Postal code'] as $field => $label)
                        <div class="mc-form-field"><label for="lead-{{ $field }}">{{ $label }}</label><input id="lead-{{ $field }}" name="{{ $field }}" value="{{ old($field, $lead?->{$field}) }}">@error($field)<small class="text-danger">{{ $message }}</small>@enderror</div>
                    @endforeach
                    @foreach (['address' => 'Address', 'description' => 'Description'] as $field => $label)
                        @php
                            $plain = $lead
                                ? html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", (string) $lead->{$field})), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                                : '';
                        @endphp
                        <div class="mc-form-field"><label for="lead-{{ $field }}">{{ $label }}</label><textarea id="lead-{{ $field }}" name="{{ $field }}" rows="{{ $field === 'description' ? 5 : 3 }}">{{ old($field, $plain) }}</textarea>@error($field)<small class="text-danger">{{ $message }}</small>@enderror</div>
                    @endforeach
                </div>
                <div class="mc-form-field"><label for="lead-tags">Tags (comma separated)</label><input id="lead-tags" name="tags" type="text" maxlength="2000" value="{{ old('tags', $tags) }}">@error('tags')<small class="text-danger">{{ $message }}</small>@enderror</div>
                @if ($leadCustomFields->isNotEmpty())
                    <fieldset class="mc-group-field"><legend>Lead custom fields</legend>
                        <div class="mc-customer-form-grid">
                            @foreach ($leadCustomFields as $field)
                                @php
                                    $key = 'custom_fields.leads.'.$field->id;
                                    $name = 'custom_fields[leads]['.$field->id.']';
                                    $raw = $customFieldValues[$field->id] ?? $field->default_value ?? '';
                                    $plain = $customFields->plainText($raw);
                                    $choices = $customFields->options($field);
                                @endphp
                                <div class="mc-form-field">
                                    <label for="lead-field-{{ $field->id }}">{{ $field->name }}@if ($field->required) <span aria-hidden="true">*</span>@endif</label>
                                    @if ($field->type === 'textarea')
                                        <textarea id="lead-field-{{ $field->id }}" name="{{ $name }}" rows="4" @required($field->required)>{{ old($key, $plain) }}</textarea>
                                    @elseif (in_array($field->type, ['select', 'multiselect'], true))
                                        @php($selected = old($key, $field->type === 'multiselect' ? array_map('trim', explode(',', $raw)) : $plain))
                                        <select id="lead-field-{{ $field->id }}" name="{{ $name }}{{ $field->type === 'multiselect' ? '[]' : '' }}" @if($field->type === 'multiselect') multiple @endif @required($field->required)>
                                            @if ($field->type === 'select')<option value="">Not selected</option>@endif
                                            @foreach ($choices as $choice)<option value="{{ $choice }}" @selected($field->type === 'multiselect' ? in_array($choice, (array) $selected, true) : $choice === $selected)>{{ $choice }}</option>@endforeach
                                        </select>
                                    @elseif ($field->type === 'checkbox')
                                        @php($selected = (array) old($key, array_map('trim', array_filter(explode(',', $raw)))))
                                        <div class="mc-group-field"><div>@foreach ($choices as $choice)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>@endforeach</div></div>
                                    @elseif ($field->type === 'link')
                                        @php($link = $customFields->linkValue($raw))
                                        <input id="lead-field-{{ $field->id }}" name="{{ $name }}[url]" type="url" placeholder="https://example.com" maxlength="2000" value="{{ old($key.'.url', $link['url']) }}" @required($field->required)>
                                        <input name="{{ $name }}[title]" type="text" placeholder="Link title" maxlength="255" value="{{ old($key.'.title', $link['title']) }}">
                                    @else
                                        @php($inputType = match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', default => 'text' })
                                        <input id="lead-field-{{ $field->id }}" name="{{ $name }}" type="{{ $inputType }}" value="{{ old($key, $field->type === 'date_picker_time' ? str_replace(' ', 'T', substr($plain, 0, 16)) : $plain) }}" @required($field->required)>
                                    @endif
                                    @error($key)<small class="text-danger">{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <fieldset class="mc-group-field"><legend>Visibility and notifications</legend><div>
                    <label><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $lead?->is_public))> Public to staff</label>
                    <label><input type="checkbox" name="notification_gap_acknowledged" value="1" @checked(old('notification_gap_acknowledged'))> I understand that assignment email and realtime notifications are not sent by Laravel yet</label>
                </div>@error('notification_gap_acknowledged')<small class="text-danger">{{ $message }}</small>@enderror</fieldset>
                <p class="mc-empty">Assignment email, realtime notifications and module hooks are not yet applied by this Laravel action.</p>
                <div class="mc-form-actions"><button class="mc-primary-action" type="submit" @disabled(! $writesEnabled)>Save lead</button></div>
            </form>
        </section>
    </div>
</x-admin-layout>
