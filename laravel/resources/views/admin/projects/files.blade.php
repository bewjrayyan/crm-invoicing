<x-admin-layout title="Project files" :heading="$project->name.' files'" description="Files recorded for this project in the database clone.">
    <a class="mc-customer-back" href="{{ route('staff.projects.show', $project) }}">← Project overview</a>
    @if ($fileWritesEnabled)
        <section class="mc-widget mc-customer-panel">
            <h2>Upload project file</h2>
            <form method="POST" action="{{ route('staff.projects.files.store', $project) }}" enctype="multipart/form-data" class="mc-customer-form">
                @csrf
                <div class="mc-form-field"><label for="project-file">File (up to 10 MB)</label><input id="project-file" type="file" name="file" required>
                    @error('file')
                        <p role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <label><input type="checkbox" name="notification_ack" value="1" required> I understand this file remains staff-private and no legacy email or notifications are sent.</label>
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Upload file</button></div>
            </form>
        </section>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Project files</h2><div class="mc-customer-records">
        @forelse ($files as $file)
            <article class="mc-ticket-message">
                <strong>{{ $file->subject ?: ($file->original_file_name ?: $file->file_name) }}</strong>
                <time>{{ $file->dateadded }}</time>
                @if ($file->description)<p>{{ $file->description }}</p>@endif
                @if (in_array($file->id, $downloadableIds, true))
                    <a href="{{ route('staff.projects.files.download', [$project, $file->id]) }}">Download {{ $file->original_file_name ?: $file->file_name }}</a>
                @else
                    <p>{{ $file->external ? 'External file delivery not migrated.' : 'File unavailable in Laravel storage.' }}</p>
                @endif
                @if ($fileWritesEnabled && in_array($file->id, $downloadableIds, true) && ($staff->isAdministrator() || (int) $file->staffid === (int) $staff->getKey()))
                    <form method="POST" action="{{ route('staff.projects.files.destroy', [$project, $file->id]) }}" onsubmit="return confirm('Move this project file to recovery storage?')">@csrf @method('DELETE')<button type="submit" class="mc-secondary-action">Delete file</button></form>
                @endif
            </article>
        @empty<p class="mc-empty">No project files found.</p>@endforelse
        @if ($files->hasPages())<div class="mc-pagination">{{ $files->links() }}</div>@endif
    </div></section>
</x-admin-layout>
