<x-admin-layout title="Tasks" heading="Tasks" description="Assigned, followed and visible tasks from the Laravel database clone.">
    <section class="mc-widget">
        <h2>Tasks</h2>
        <form method="GET" action="{{ route('staff.tasks.index') }}" class="mc-directory-search mc-task-filters">
            <label for="task-search">Search tasks</label><input id="task-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="task-status">Status</label><select id="task-status" name="status"><option value="">All statuses</option>@foreach ([1 => 'Not Started', 4 => 'In Progress', 3 => 'Testing', 2 => 'Awaiting Feedback', 5 => 'Complete'] as $id => $label)<option value="{{ $id }}" @selected($status === $id)>{{ $label }}</option>@endforeach</select>
            @if ($projectId)<input type="hidden" name="project_id" value="{{ $projectId }}">@endif
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $status || $projectId)<a href="{{ route('staff.tasks.index') }}">Clear</a>@endif
        </form>
        <div class="mc-project-list">
            @forelse ($tasks as $task)
                <article class="mc-project-item mc-task-item">
                    <a href="{{ route('staff.tasks.show', $task) }}">{{ $task->name ?: 'Task #'.$task->id }}</a>
                    <span>{{ $task->assignees->map(fn ($staff) => trim($staff->firstname.' '.$staff->lastname))->join(', ') ?: 'Unassigned' }}</span>
                    <span>{{ match ($task->status) { 1 => 'Not Started', 2 => 'Awaiting Feedback', 3 => 'Testing', 4 => 'In Progress', 5 => 'Complete', default => 'Unknown' } }}</span>
                    <span>{{ $task->duedate?->format('d-m-Y') ?: '—' }}</span>
                </article>
            @empty
                <p class="mc-empty mc-directory-empty">No visible tasks found.</p>
            @endforelse
        </div>
        @if ($tasks->hasPages())<div class="mc-pagination">{{ $tasks->links() }}</div>@endif
    </section>
</x-admin-layout>
