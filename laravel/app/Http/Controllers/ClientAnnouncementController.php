<?php

namespace App\Http\Controllers;

use App\Application\Announcements\DismissAnnouncement;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Announcement;
use App\Models\Contact;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ClientAnnouncementController extends Controller
{
    public function index(): View
    {
        return view('client.announcements.index', [
            'announcements' => Announcement::query()->where('showtousers', 1)
                ->orderByDesc('dateadded')->paginate(25),
        ]);
    }

    public function show(Announcement $announcement, LegacyHtmlPurifier $purifier): View
    {
        abort_unless($announcement->showtousers, 404);

        return view('client.announcements.show', [
            'announcement' => $announcement,
            'safeMessage' => $purifier->purify((string) $announcement->message),
        ]);
    }

    public function dismiss(Request $request, Announcement $announcement, DismissAnnouncement $dismiss): RedirectResponse
    {
        abort_unless($announcement->showtousers, 404);
        /** @var Contact $contact */
        $contact = $request->user('client');
        $dismiss->handle($announcement, (int) $contact->getKey(), false);

        return back()->with('status', 'Announcement dismissed.');
    }
}
