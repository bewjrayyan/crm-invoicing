<x-admin-layout title="Project discussion" :heading="$discussionRecord->subject" description="Project discussion and staff replies.">
    <a class="mc-customer-back" href="{{ route('staff.projects.discussions.index', $project) }}">← Project discussions</a>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <section class="mc-widget mc-customer-panel"><h2>{{ $discussionRecord->subject }}</h2>
        <div class="mc-customer-records">
            <p>{{ $discussionRecord->show_to_customer ? 'Customer-visible discussion · replies remain read-only here' : 'Internal discussion' }}</p>
            <time>{{ $discussionRecord->datecreated }}</time>
            <p class="mc-project-description">{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $discussionRecord->description)) }}</p>
        </div>
    </section>

    <section class="mc-widget mc-customer-panel"><h2>Replies</h2><div class="mc-customer-records">
        @forelse ($comments as $comment)
            <article class="mc-ticket-message">
                <strong>{{ $comment->fullname ?: ($comment->contact_id ? 'Contact #'.$comment->contact_id : 'Staff #'.$comment->staff_id) }}</strong>
                <time>{{ $comment->created }}</time>
                <p class="mc-project-description">{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $comment->content)) }}</p>
                @if ($comment->file_name)<p>Legacy attachment: {{ $comment->file_name }} (download not migrated)</p>@endif
            </article>
        @empty<p class="mc-empty">No replies yet.</p>@endforelse
        @if ($comments->hasPages())<div class="mc-pagination">{{ $comments->links() }}</div>@endif
    </div></section>

    @if ($canReply)
        <section class="mc-widget mc-customer-panel"><h2>Add staff reply</h2><div class="mc-customer-records">
            <form method="POST" action="{{ route('staff.projects.discussions.comments.store', [$project, $discussionRecord->id]) }}" class="mc-ticket-note-form">@csrf
                <label for="discussion-reply">Reply</label><textarea id="discussion-reply" name="content" rows="5" maxlength="10000" @error('content') aria-describedby="discussion-reply-error" @enderror required>{{ old('content') }}</textarea>
                @error('content')<p id="discussion-reply-error" role="alert">{{ $message }}</p>@enderror
                <label><input type="checkbox" name="notification_ack" value="1" required> I understand legacy email and notifications will not be sent</label>
                <button type="submit" class="mc-primary-action">Add reply</button>
            </form>
        </div></section>
    @endif
</x-admin-layout>
