<x-admin-layout title="Goal" :heading="$record->subject" description="Goal details and progress.">
    <section class="mc-widget mc-customer-panel">
        <div class="mc-customer-toolbar"><a href="{{ route('staff.goals.index') }}">Back to goals</a>@if ($writesEnabled && auth('staff')->user()->canPerform('edit', 'goals'))<a class="mc-primary-action" href="{{ route('staff.goals.edit', $record->id) }}">Edit goal</a>@endif</div>
        <dl class="mc-customer-fields">
            <div class="mc-customer-field"><dt>Type</dt><dd>{{ $types[$record->goal_type] ?? 'Module type #'.$record->goal_type }}</dd></div>
            <div class="mc-customer-field"><dt>Staff</dt><dd>{{ $record->staff_id ? ($member ? trim($member->firstname.' '.$member->lastname) : 'Staff #'.$record->staff_id) : 'All staff' }}</dd></div>
            <div class="mc-customer-field"><dt>Period</dt><dd>{{ $record->start_date }} — {{ $record->end_date }}</dd></div>
            <div class="mc-customer-field"><dt>Contract type</dt><dd>{{ $contractType ?: '—' }}</dd></div>
            <div class="mc-customer-field"><dt>Target</dt><dd>{{ number_format($record->achievement, 2) }}</dd></div>
            <div class="mc-customer-field"><dt>Achieved</dt><dd>{{ $progress['total'] === null ? 'Unavailable for this module type' : number_format($progress['total'], 2) }}</dd></div>
            <div class="mc-customer-field"><dt>Progress</dt><dd>@if ($progress['total'] !== null){{ number_format($progress['percent'], 2) }}%@else — @endif</dd></div>
            <div class="mc-customer-field"><dt>Notification status</dt><dd>{{ $record->notified ? 'Processed' : 'Not processed' }}</dd></div>
            <div class="mc-customer-field"><dt>Notify on success</dt><dd>{{ $record->notify_when_achieve ? 'Yes' : 'No' }}</dd></div>
            <div class="mc-customer-field"><dt>Notify on failure</dt><dd>{{ $record->notify_when_fail ? 'Yes' : 'No' }}</dd></div>
        </dl>
        <h2>Description</h2><p class="mc-project-description">{{ $record->description ?: 'No description.' }}</p>
        @if ($writesEnabled && auth('staff')->user()->canPerform('delete', 'goals'))
            <form method="POST" action="{{ route('staff.goals.destroy', $record->id) }}" class="mc-customer-form">@csrf @method('DELETE')
                <label><input type="checkbox" name="confirm_delete" value="1" required> Confirm deletion of this goal</label>
                <button type="submit" class="mc-primary-action">Delete goal</button>
            </form>
        @endif
    </section>
</x-admin-layout>
