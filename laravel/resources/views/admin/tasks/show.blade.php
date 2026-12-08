<x-admin-layout title="Task" :heading="$task->name ?: 'Task #'.$task->id" description="Task details and assigned team.">
    <a class="mc-customer-back" href="{{ route('staff.tasks.index') }}">← Tasks</a>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if ($taskWritesEnabled)<p class="mc-project-description">Task activity is enabled on this database clone. Legacy hooks and notifications are not yet migrated.</p>@endif
    <section class="mc-widget mc-customer-panel"><h2>Task details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Status' => match ($task->status) { 1 => 'Not Started', 2 => 'Awaiting Feedback', 3 => 'Testing', 4 => 'In Progress', 5 => 'Complete', default => 'Unknown' },
            'Priority' => match ($task->priority) { 1 => 'Low', 2 => 'Medium', 3 => 'High', 4 => 'Urgent', default => '—' },
            'Start Date' => $task->startdate?->format('d-m-Y'),
            'Due Date' => $task->duedate?->format('d-m-Y'),
            'Finished' => $task->datefinished?->format('d-m-Y H:i'),
            'Creator' => $task->creator ? trim($task->creator->firstname.' '.$task->creator->lastname) : '—',
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
        @if ($project && $canViewProject)<div class="mc-customer-field"><dt>Project</dt><dd><a href="{{ route('staff.projects.show', $project) }}">{{ $project->name }}</a></dd></div>@endif
    </dl></section>
    @if ($canChangeStatus)
        <section class="mc-widget mc-customer-panel"><h2>Change status</h2>
            <form method="POST" action="{{ route('staff.tasks.status.update', $task) }}" class="mc-ticket-status-form">@csrf
                <label for="task-status">Status</label><select id="task-status" name="status" required>@foreach ([1 => 'Not Started', 4 => 'In Progress', 3 => 'Testing', 2 => 'Awaiting Feedback', 5 => 'Complete'] as $id => $label)<option value="{{ $id }}" @selected($task->status === $id)>{{ $label }}</option>@endforeach</select>
                <label><input type="checkbox" name="notification_ack" value="1" required> I understand legacy notifications will not be sent</label>
                <button class="mc-primary-action" type="submit">Save status</button>
            </form>
        </section>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Assignees</h2><div class="mc-customer-records">@forelse ($task->assignees as $assignee)<span class="mc-customer-group">{{ trim($assignee->firstname.' '.$assignee->lastname) }}</span>@empty<p class="mc-empty">No assignees.</p>@endforelse</div></section>
    <section class="mc-widget mc-customer-panel"><h2>Followers</h2><div class="mc-customer-records">@forelse ($task->followers as $follower)<span class="mc-customer-group">{{ trim($follower->firstname.' '.$follower->lastname) }}</span>@empty<p class="mc-empty">No followers.</p>@endforelse</div></section>
    @if ($task->description)<section class="mc-widget mc-customer-panel"><h2>Description</h2><p class="mc-project-description">{{ $task->description }}</p></section>@endif
    <section class="mc-widget mc-customer-panel"><h2>Checklist</h2><div class="mc-customer-records">@forelse ($task->checklistItems as $item)<div class="mc-task-checklist-item">@if ($taskWritesEnabled)<form method="POST" action="{{ route('staff.tasks.checklist.toggle', [$task, $item->id]) }}">@csrf<button type="submit" class="mc-invoice-secondary" aria-label="{{ $item->finished ? 'Reopen' : 'Complete' }} checklist item">{{ $item->finished ? '☑' : '□' }}</button></form>@else<span aria-hidden="true">{{ $item->finished ? '☑' : '□' }}</span>@endif<span>{{ $item->description }}</span><span class="sr-only">{{ $item->finished ? 'Completed' : 'Incomplete' }}</span></div>@empty<p class="mc-empty">No checklist items.</p>@endforelse
        @if ($taskWritesEnabled)<form method="POST" action="{{ route('staff.tasks.checklist.store', $task) }}" class="mc-ticket-note-form">@csrf<label for="checklist-description">New checklist item</label><textarea id="checklist-description" name="description" rows="2" maxlength="2000" required>{{ old('description') }}</textarea><button type="submit" class="mc-primary-action">Add checklist item</button></form>@endif
    </div></section>
    <section class="mc-widget mc-customer-panel"><h2>Comments</h2><div class="mc-customer-records">@forelse ($task->comments as $comment)<article class="mc-ticket-message"><strong>{{ $comment->author ? trim($comment->author->firstname.' '.$comment->author->lastname) : ($comment->contact_id ? 'Contact #'.$comment->contact_id : 'Staff #'.$comment->staffid) }}</strong><time>{{ $comment->dateadded?->format('d-m-Y H:i') }}</time><p>{{ $comment->content === '[task_attachment]' ? 'Attachment (file unavailable on this page)' : $comment->content }}</p></article>@empty<p class="mc-empty">No comments.</p>@endforelse
        @if ($taskWritesEnabled)<form method="POST" action="{{ route('staff.tasks.comments.store', $task) }}" class="mc-ticket-note-form">@csrf<label for="task-comment">Add comment</label><textarea id="task-comment" name="content" rows="4" maxlength="10000" required>{{ old('content') }}</textarea><label><input type="checkbox" name="notification_ack" value="1" required> I understand legacy notifications will not be sent</label><button type="submit" class="mc-primary-action">Add comment</button></form>@endif
    </div></section>
</x-admin-layout>
