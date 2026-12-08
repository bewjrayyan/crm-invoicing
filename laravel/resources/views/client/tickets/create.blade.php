<x-client-layout title="Open a ticket" heading="Open a ticket" description="Send a new support request.">
    <a href="{{ route('client.tickets.index') }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All tickets</a>
    <form method="POST" action="{{ route('client.tickets.store') }}" enctype="multipart/form-data" class="grid gap-5 rounded-2xl border border-slate-800 bg-slate-900 p-5">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $token }}">
        <div>
            <label for="ticket-subject" class="mb-2 block text-sm font-medium">Subject</label>
            <input id="ticket-subject" name="subject" value="{{ old('subject') }}" maxlength="300" required class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white focus:border-blue-400 focus:outline-none">
            @error('subject')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
        </div>
        @if ($projects->isNotEmpty())
            <div>
                <label for="ticket-project" class="mb-2 block text-sm font-medium">Project (optional)</label>
                <select id="ticket-project" name="project_id" class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="">No project</option>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id', request()->query('project_id')) == $project->id)>{{ $project->name }}</option>@endforeach</select>
                @error('project_id')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="ticket-department" class="mb-2 block text-sm font-medium">Department</label>
                <select id="ticket-department" name="department" required class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="">Select department</option>@foreach ($departments as $department)<option value="{{ $department->departmentid }}" @selected(old('department', $departments->count() === 1 ? $department->departmentid : null) == $department->departmentid)>{{ $department->name }}</option>@endforeach</select>
                @error('department')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="ticket-priority" class="mb-2 block text-sm font-medium">Priority</label>
                <select id="ticket-priority" name="priority" required class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="">Select priority</option>@foreach ($priorities as $priority)<option value="{{ $priority->priorityid }}" @selected(old('priority', 2) == $priority->priorityid)>{{ $priority->name }}</option>@endforeach</select>
                @error('priority')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
        @if ($services->isNotEmpty())
            <div>
                <label for="ticket-service" class="mb-2 block text-sm font-medium">Service (optional)</label>
                <select id="ticket-service" name="service" class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"><option value="">No service</option>@foreach ($services as $service)<option value="{{ $service->serviceid }}" @selected(old('service') == $service->serviceid)>{{ $service->name }}</option>@endforeach</select>
                @error('service')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif
        @foreach ($customFields as $field)
            @php
                $fieldName = 'custom_fields[tickets]['.$field->id.']';
                $oldKey = 'custom_fields.tickets.'.$field->id;
                $fieldOptions = $customFieldOptions[$field->id] ?? [];
                $initial = old($oldKey, $field->default_value);
            @endphp
            <fieldset class="grid gap-2">
                <legend class="text-sm font-medium">{{ $field->name }}@if ($field->required) <span class="text-red-300">*</span>@endif</legend>
                @if ($field->type === 'textarea')
                    <textarea id="custom-field-{{ $field->id }}" name="{{ $fieldName }}" rows="4" maxlength="10000" @required($field->required) class="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-white">{{ $initial }}</textarea>
                @elseif ($field->type === 'select')
                    <select id="custom-field-{{ $field->id }}" name="{{ $fieldName }}" @required($field->required) class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
                        <option value="">Select an option</option>
                        @foreach ($fieldOptions as $option)<option value="{{ $option }}" @selected($initial === $option)>{{ $option }}</option>@endforeach
                    </select>
                @elseif ($field->type === 'multiselect')
                    @php $selected = (array) old($oldKey, array_map('trim', explode(',', (string) $field->default_value))); @endphp
                    <select id="custom-field-{{ $field->id }}" name="{{ $fieldName }}[]" multiple @required($field->required) class="min-h-24 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
                        @foreach ($fieldOptions as $option)<option value="{{ $option }}" @selected(in_array($option, $selected, true))>{{ $option }}</option>@endforeach
                    </select>
                @elseif ($field->type === 'checkbox')
                    @php $selected = (array) old($oldKey, array_map('trim', explode(',', (string) $field->default_value))); @endphp
                    <div class="flex flex-wrap gap-4">
                        @foreach ($fieldOptions as $option)
                            <label class="inline-flex min-h-11 items-center gap-2 text-sm text-slate-200"><input type="checkbox" name="{{ $fieldName }}[]" value="{{ $option }}" @checked(in_array($option, $selected, true))>{{ $option }}</label>
                        @endforeach
                    </div>
                @elseif ($field->type === 'link')
                    <input id="custom-field-{{ $field->id }}" type="url" name="{{ $fieldName }}[url]" value="{{ old($oldKey.'.url') }}" placeholder="https://example.com" @required($field->required) class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
                    <input type="text" name="{{ $fieldName }}[title]" value="{{ old($oldKey.'.title') }}" maxlength="255" placeholder="Link title (optional)" class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
                @else
                    <input id="custom-field-{{ $field->id }}" type="{{ match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', default => 'text' } }}" name="{{ $fieldName }}" value="{{ $initial }}" @if ($field->type === 'number') step="any" @endif @if ($field->type === 'colorpicker') placeholder="#AABBCC" @endif @required($field->required) class="min-h-11 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-white">
                @endif
                @error($oldKey)<p class="text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
                @error($oldKey.'.url')<p class="text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </fieldset>
        @endforeach
        <div>
            <label for="ticket-message" class="mb-2 block text-sm font-medium">Message</label>
            <textarea id="ticket-message" name="message" rows="8" maxlength="10000" required class="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-white focus:border-blue-400 focus:outline-none">{{ old('message') }}</textarea>
            @error('message')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
        </div>
        @if ($attachmentWritesEnabled && $maximumAttachments > 0)
            <div>
                <label for="ticket-attachments" class="mb-2 block text-sm font-medium">Attachments (up to {{ $maximumAttachments }}, 10 MB each)</label>
                <input id="ticket-attachments" type="file" name="attachments[]" multiple class="block w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-sm text-white">
                @error('attachments')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
                @error('attachments.*')<p class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif
        <label class="flex items-start gap-3 text-sm text-slate-300"><input type="checkbox" name="no_email_ack" value="1" required class="mt-1">I understand this ticket is saved without sending an email notification.</label>
        @error('no_email_ack')<p class="text-sm text-red-300" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="min-h-11 justify-self-start rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-500">Submit ticket</button>
    </form>
</x-client-layout>
