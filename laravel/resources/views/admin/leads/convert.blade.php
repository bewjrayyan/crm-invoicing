<x-admin-layout title="Convert lead" :heading="'Convert '.$lead->name" description="Create a customer and primary contact from this lead.">
    <a class="mc-customer-back" href="{{ route('staff.leads.show', $lead) }}">← Lead</a>
    <section class="mc-widget mc-customer-panel">
        <h2>Lead conversion</h2>
        @if ($alreadyConverted)<p class="mc-empty">This lead has already been converted. No second customer will be created.</p>@endif
        @if ($hasUnmappableFields)<p class="mc-empty">This lead has a missing, inactive or restricted custom field. Conversion is paused until an administrator reviews it.</p>@endif
        @if ($gdprDeletesLead)<p class="mc-empty">The GDPR delete-after-conversion setting is active. This action is unavailable until that deletion and proposal transfer are migrated.</p>@endif
        @if (! $writesEnabled && ! $alreadyConverted && ! $hasUnmappableFields && ! $gdprDeletesLead)<p class="mc-empty">Lead conversion writes are disabled on this clone.</p>@endif
        @if ($errors->any())<div role="alert" class="mc-empty"><p>Conversion was not saved:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if ($writesEnabled)
            <form method="POST" action="{{ route('staff.leads.convert.store', $lead) }}" class="mc-customer-form">
                @csrf
                <label for="convert-company">Company</label><input id="convert-company" name="company" required maxlength="100" value="{{ old('company', $lead->company ?: $lead->name) }}">
                <label for="convert-firstname">First name</label><input id="convert-firstname" name="firstname" required maxlength="300" value="{{ old('firstname', $firstName) }}">
                <label for="convert-lastname">Last name</label><input id="convert-lastname" name="lastname" required maxlength="300" value="{{ old('lastname', $lastName) }}">
                <label for="convert-email">Contact email</label><input id="convert-email" type="email" name="email" required maxlength="100" value="{{ old('email', $lead->email) }}">
                <label for="convert-password">Contact password</label><input id="convert-password" type="password" name="password" required minlength="12" autocomplete="new-password">
                <label for="convert-phone">Phone</label><input id="convert-phone" name="phonenumber" maxlength="30" value="{{ old('phonenumber', $lead->phonenumber) }}">
                <label for="convert-title">Title</label><input id="convert-title" name="title" maxlength="100" value="{{ old('title', $lead->title) }}">
                <label for="convert-website">Website</label><input id="convert-website" name="website" maxlength="150" value="{{ old('website', $lead->website) }}">
                <label for="convert-address">Address</label><input id="convert-address" name="address" maxlength="100" value="{{ old('address', $lead->address) }}">
                <label for="convert-city">City</label><input id="convert-city" name="city" maxlength="100" value="{{ old('city', $lead->city) }}">
                <label for="convert-state">State</label><input id="convert-state" name="state" maxlength="50" value="{{ old('state', $lead->state) }}">
                <label for="convert-zip">ZIP</label><input id="convert-zip" name="zip" maxlength="15" value="{{ old('zip', $lead->zip) }}">
                <label for="convert-country">Country</label><select id="convert-country" name="country" required><option value="0">None</option>@foreach ($countries as $country)<option value="{{ $country->country_id }}" @selected((int) old('country', $lead->country) === (int) $country->country_id)>{{ $country->short_name }}</option>@endforeach</select>
                @if ($leadFields->isNotEmpty())
                    <fieldset><legend>Lead custom fields</legend>
                        <p>Select a destination for every populated field. A column merge overwrites the entered value for that column.</p>
                        @foreach ($leadFields as $field)
                            <div class="mc-customer-field">
                                <label for="convert-field-{{ $field->fieldid }}">{{ $field->name }}: {{ $field->value }}</label>
                                <select id="convert-field-{{ $field->fieldid }}" name="field_mapping[{{ $field->fieldid }}][mode]" required>
                                    @foreach (['customer_custom' => 'Copy to customer custom field', 'customer_column' => 'Merge into customer column', 'contact_column' => 'Merge into contact column', 'contact_custom' => 'Copy to contact custom field', 'skip' => 'Do not merge'] as $mode => $label)
                                        <option value="{{ $mode }}" @selected(old('field_mapping.'.$field->fieldid.'.mode', 'customer_custom') === $mode)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <label for="convert-customer-column-{{ $field->fieldid }}">Customer column (if selected)</label>
                                <select id="convert-customer-column-{{ $field->fieldid }}" name="field_mapping[{{ $field->fieldid }}][customer_column]">
                                    <option value="">Choose column</option>
                                    @foreach (['company', 'vat', 'phonenumber', 'website', 'address', 'city', 'state', 'zip'] as $column)
                                        <option value="{{ $column }}" @selected(old('field_mapping.'.$field->fieldid.'.customer_column') === $column)>{{ str_replace('_', ' ', ucfirst($column)) }}</option>
                                    @endforeach
                                </select>
                                <label for="convert-contact-column-{{ $field->fieldid }}">Contact column (if selected)</label>
                                <select id="convert-contact-column-{{ $field->fieldid }}" name="field_mapping[{{ $field->fieldid }}][contact_column]">
                                    <option value="">Choose column</option>
                                    @foreach (['firstname', 'lastname', 'phonenumber', 'title'] as $column)
                                        <option value="{{ $column }}" @selected(old('field_mapping.'.$field->fieldid.'.contact_column') === $column)>{{ str_replace('_', ' ', ucfirst($column)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </fieldset>
                @endif
                <label><input type="checkbox" name="transfer_notes" value="1" @checked(old('transfer_notes'))> Copy lead notes to the customer</label>
                <label><input type="checkbox" name="transfer_consent" value="1" @checked(old('transfer_consent'))> Copy recorded consents to the primary contact</label>
                <label><input type="checkbox" name="delivery_gap_acknowledged" value="1" required> I understand that matching unassigned email tickets will be transferred, but outbound email and module hooks are not yet processed by Laravel.</label>
                <button class="mc-primary-action" type="submit">Convert to customer</button>
            </form>
        @endif
    </section>
</x-admin-layout>
