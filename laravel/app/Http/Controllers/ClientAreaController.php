<?php

namespace App\Http\Controllers;

use App\Application\Announcements\AnnouncementFeed;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientAreaController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, AnnouncementFeed $feed): View
    {
        /** @var Contact $contact */
        $contact = $request->user('client');

        return view('client.dashboard', [
            'contact' => $contact,
            'announcements' => $feed->undismissed((int) $contact->getKey(), false, 5),
        ]);
    }
}
