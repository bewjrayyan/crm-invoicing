<x-admin-layout title="Project" :heading="$project->name" description="Project overview and assigned team.">
    <a class="mc-customer-back" href="{{ route('staff.projects.index') }}">← Projects</a>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="mc-widget mc-customer-panel"><h2>{{ $project->name }}</h2><dl class="mc-customer-fields">
        @foreach ([
            'Customer' => $project->customer?->company ?: 'Customer #'.$project->clientid,
            'Status' => match ($project->status) { 1 => 'Not Started', 2 => 'In Progress', 3 => 'On Hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' },
            'Start Date' => $project->start_date?->format('d-m-Y'),
            'Deadline' => $project->deadline?->format('d-m-Y'),
            'Progress' => ($project->progress ?? 0).'%',
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    <section class="mc-widget mc-customer-panel"><h2>Team</h2><div class="mc-customer-records">@forelse ($project->members as $member)<span class="mc-customer-group">{{ trim($member->firstname.' '.$member->lastname) }}</span>@empty<p class="mc-empty">No team members assigned.</p>@endforelse</div></section>
    <p><a class="mc-customer-back" href="{{ route('staff.tasks.index', ['project_id' => $project->id]) }}">View project tasks →</a></p>
    <p><a class="mc-customer-back" href="{{ route('staff.projects.discussions.index', $project) }}">View project discussions →</a></p>
    <p><a class="mc-customer-back" href="{{ route('staff.projects.files.index', $project) }}">View project files →</a></p>
    @if ($project->description)<section class="mc-widget mc-customer-panel"><h2>Description</h2><p class="mc-project-description">{{ $project->description }}</p></section>@endif
    <section class="mc-widget mc-customer-panel"><h2>My project notes</h2><div class="mc-customer-records">
        @forelse ($notes as $note)
            <article class="mc-ticket-message"><strong>{{ $note->title ?: 'Untitled note' }}</strong><time>{{ $note->dateadded }}</time><p>{{ $note->content }}</p>
                @if ($notesWritesEnabled)
                    <form method="POST" action="{{ route('staff.projects.notes.update', [$project, $note->id]) }}" class="mc-ticket-note-form">@csrf @method('PUT')<label for="note-title-{{ $note->id }}">Title</label><input id="note-title-{{ $note->id }}" name="title" maxlength="255" value="{{ $note->title }}"><label for="note-content-{{ $note->id }}">Content</label><textarea id="note-content-{{ $note->id }}" name="content" rows="3" maxlength="10000" required>{{ $note->content }}</textarea><button type="submit" class="mc-primary-action">Save note</button></form>
                    <form method="POST" action="{{ route('staff.projects.notes.destroy', [$project, $note->id]) }}">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete" onclick="return confirm('Delete this note?')">Delete note</button></form>
                @endif
            </article>
        @empty<p class="mc-empty">No notes for your account.</p>@endforelse
        @if ($notesWritesEnabled)<form method="POST" action="{{ route('staff.projects.notes.store', $project) }}" class="mc-ticket-note-form">@csrf<label for="new-project-note-title">Title</label><input id="new-project-note-title" name="title" maxlength="255" value="{{ old('title') }}"><label for="new-project-note-content">Content</label><textarea id="new-project-note-content" name="content" rows="4" maxlength="10000" required>{{ old('content') }}</textarea><button type="submit" class="mc-primary-action">Add note</button></form>@endif
    </div></section>
</x-admin-layout>
