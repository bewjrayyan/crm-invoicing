<x-client-layout :title="$project->name.' files'" :heading="$project->name.' files'" description="Files shared with your company on this project.">
    <a href="{{ route('client.projects.show', $project) }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← Project overview</a>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Shared project files"><ul class="divide-y divide-slate-800">
        @forelse ($files as $file)
            <li class="flex min-h-16 flex-wrap items-center justify-between gap-3 px-5 py-4"><span><span class="block text-sm font-medium text-white">{{ $file->subject ?: ($file->original_file_name ?: $file->file_name) }}</span><span class="mt-1 block text-xs text-slate-400">{{ $file->dateadded }}</span></span>@if (in_array($file->id, $downloadableIds, true))<a href="{{ route('client.projects.files.download', [$project, $file->id]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-600 px-4 text-sm text-blue-300 hover:bg-slate-800">Download</a>@else<span class="text-sm text-slate-400">File unavailable</span>@endif</li>
        @empty<li class="p-8 text-center text-sm text-slate-400">No shared files.</li>@endforelse
    </ul>@if ($files->hasPages())<div class="border-t border-slate-800 p-5">{{ $files->links() }}</div>@endif</section>
</x-client-layout>
