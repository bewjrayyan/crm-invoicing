<x-admin-layout title="Project discussions" :heading="$project->name.' discussions'" description="Project conversations from the database clone.">
    <a class="mc-customer-back" href="{{ route('staff.projects.show', $project) }}">← Project overview</a>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <section class="mc-widget mc-customer-panel"><h2>Discussions</h2><div class="mc-customer-records">
        @forelse ($discussions as $discussion)
            <article class="mc-task-checklist-item mc-project-discussion-row">
                <a href="{{ route('staff.projects.discussions.show', [$project, $discussion->id]) }}">{{ $discussion->subject }}</a>
                <span>{{ $discussion->show_to_customer ? 'Customer-visible' : 'Internal' }}</span>
                <time>{{ $discussion->last_activity ?: $discussion->datecreated }}</time>
            </article>
        @empty<p class="mc-empty">No discussions yet.</p>@endforelse
        @if ($discussions->hasPages())<div class="mc-pagination">{{ $discussions->links() }}</div>@endif
    </div></section>

    @if ($writesEnabled)
        <section class="mc-widget mc-customer-panel"><h2>New internal discussion</h2><div class="mc-customer-records">
            <p>Customer-visible discussions, email and legacy notifications remain under CodeIgniter ownership.</p>
            <form method="POST" action="{{ route('staff.projects.discussions.store', $project) }}" class="mc-ticket-note-form">@csrf
                <label for="discussion-subject">Subject</label><input id="discussion-subject" name="subject" maxlength="500" value="{{ old('subject') }}" @error('subject') aria-describedby="discussion-subject-error" @enderror required>
                @error('subject')<p id="discussion-subject-error" role="alert">{{ $message }}</p>@enderror
                <label for="discussion-description">Description</label><textarea id="discussion-description" name="description" rows="5" maxlength="10000" @error('description') aria-describedby="discussion-description-error" @enderror required>{{ old('description') }}</textarea>
                @error('description')<p id="discussion-description-error" role="alert">{{ $message }}</p>@enderror
                <label><input type="checkbox" name="notification_ack" value="1" required> I understand legacy email and notifications will not be sent</label>
                <button type="submit" class="mc-primary-action">Create internal discussion</button>
            </form>
        </div></section>
    @endif
</x-admin-layout>
