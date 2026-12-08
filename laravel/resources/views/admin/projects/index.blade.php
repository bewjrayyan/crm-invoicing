<x-admin-layout title="Projects" heading="Projects" description="Project overview from the Laravel database clone.">
    @if ($canCreate)<a class="mc-primary-action" href="{{ route('staff.projects.records.create') }}">Create project</a>@endif
    <section class="mc-widget">
        <h2>Projects</h2>
        <form method="GET" action="{{ route('staff.projects.index') }}" class="mc-directory-search"><label for="project-search">Search projects</label><input id="project-search" name="q" value="{{ $search }}" maxlength="100"><button type="submit" class="mc-primary-action">Search</button></form>
        <div class="mc-project-list">
            @forelse ($projects as $project)
                <article class="mc-project-item"><a href="{{ route('staff.projects.show', $project) }}">{{ $project->name }}</a><span>{{ $project->customer?->company ?: 'Customer #'.$project->clientid }}</span><span>{{ match ($project->status) { 1 => 'Not Started', 2 => 'In Progress', 3 => 'On Hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' } }}</span><span>{{ $project->start_date?->format('d-m-Y') }}</span></article>
            @empty
                <p class="mc-empty mc-directory-empty">No projects found.</p>
            @endforelse
        </div>
        @if ($projects->hasPages())<div class="mc-pagination">{{ $projects->links() }}</div>@endif
    </section>
</x-admin-layout>
