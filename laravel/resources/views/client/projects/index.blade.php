<x-client-layout title="Projects" heading="Projects" description="Projects associated with your company.">
    <nav class="flex flex-wrap gap-2" aria-label="Project status">
        @foreach ([null => 'Active', 1 => 'Not started', 2 => 'In progress', 3 => 'On hold', 4 => 'Finished', 5 => 'Cancelled'] as $code => $label)
            <a href="{{ $code === null ? route('client.projects.index') : route('client.projects.index', ['status' => $code]) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium {{ $status === $code ? 'bg-blue-600 text-white' : 'bg-slate-800 text-slate-200 hover:bg-slate-700' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ $status === null ? route('client.projects.index') : route('client.projects.index', ['status' => $status]) }}" class="flex flex-wrap gap-3" role="search">
        <label for="project-search" class="sr-only">Search projects</label>
        <input id="project-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search projects" class="min-h-11 min-w-56 flex-1 rounded-lg border border-slate-700 bg-slate-900 px-4 text-sm text-white placeholder:text-slate-400 focus:border-blue-400 focus:outline-none">
        <button class="min-h-11 rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-500">Search</button>
    </form>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Projects">
        <div class="divide-y divide-slate-800">
            @forelse ($projects as $project)
                <a href="{{ route('client.projects.show', $project) }}" class="flex min-h-20 flex-wrap items-center justify-between gap-4 p-5 hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                    <span><span class="block font-semibold text-white">{{ $project->name }}</span><span class="mt-1 block text-sm text-slate-400">#{{ $project->id }} · Started {{ $project->start_date?->format('d M Y') ?: '—' }}</span></span>
                    <span class="flex flex-wrap items-center gap-3 text-sm"><span class="text-slate-300">{{ max(0, min(100, (int) $project->progress)) }}%</span><span class="rounded-full border border-slate-600 px-3 py-1 text-slate-200">{{ match ($project->status) { 1 => 'Not started', 2 => 'In progress', 3 => 'On hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' } }}</span></span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-slate-400">No projects found.</p>
            @endforelse
        </div>
        @if ($projects->hasPages())<div class="border-t border-slate-800 p-5">{{ $projects->links() }}</div>@endif
    </section>
</x-client-layout>
