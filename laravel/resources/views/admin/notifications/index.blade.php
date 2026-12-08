<x-admin-layout title="Notifications" heading="Notifications" description="Your staff notifications.">
    <section class="mc-widget">
        <div class="mc-notification-toolbar">
            <h2>{{ $unreadCount }} unread</h2>
            @if ($writesEnabled && ($unreadCount > 0 || $newCount > 0))
                <form method="POST" action="{{ route('staff.notifications.read-all') }}">@csrf<button type="submit" class="mc-primary-action">Mark all as read</button></form>
            @endif
            <a href="{{ route('staff.announcements.index') }}">Announcements</a>
        </div>
        <form method="GET" action="{{ route('staff.notifications.index') }}" class="mc-directory-search">
            <label for="notification-status">Status</label>
            <select id="notification-status" name="status"><option value="">All notifications</option><option value="unread" @selected($status === 'unread')>Unread</option><option value="read" @selected($status === 'read')>Read</option></select>
            <button type="submit" class="mc-primary-action">Filter</button>
        </form>
        <div class="mc-notification-list">
            @forelse ($notifications as $notification)
                @php($message = $messages[$notification->id])
                <article @class(['mc-notification', 'is-unread' => ! $notification->isread_inline]) aria-labelledby="notification-{{ $notification->id }}">
                    <div class="mc-notification-content">
                        <div class="mc-notification-meta"><strong>{{ $notification->isread_inline ? 'Read' : 'Unread' }}</strong><time>{{ $notification->date }}</time></div>
                        @if ($notification->fromcompany === null && ($notification->fromuserid || $notification->fromclientid))<p class="mc-notification-sender">{{ $notification->from_fullname }}@if ($notification->fromclientid) · Customer @endif</p>@endif
                        <p id="notification-{{ $notification->id }}" class="mc-notification-message">{{ $message['message'] }}</p>
                        @if ($message['details_unavailable'])<p class="mc-notification-sender">Some notification details are unavailable.</p>@endif
                        @if ($message['url'])<a class="mc-notification-link" href="{{ $message['url'] }}">Open related record</a>@endif
                    </div>
                    @if ($writesEnabled && ! $notification->isread_inline)
                        <form method="POST" action="{{ route('staff.notifications.read', $notification->id) }}">@csrf<button type="submit" class="mc-primary-action">Mark as read<span class="sr-only"> notification {{ $notification->id }}</span></button></form>
                    @endif
                </article>
            @empty<p class="mc-empty">No notifications found.</p>@endforelse
        </div>
        @if ($notifications->hasPages())<div class="mc-pagination">{{ $notifications->links() }}</div>@endif
    </section>
</x-admin-layout>
