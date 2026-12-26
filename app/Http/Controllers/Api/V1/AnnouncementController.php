<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Announcement\Models\Announcement;
use App\Domains\Announcement\Services\AnnouncementService;
use Illuminate\Http\Request;

/** Site announcements for the Android and iOS apps. */
class AnnouncementController extends ContentController
{
    public function __construct(private AnnouncementService $announcements) {}

    public function index(Request $request)
    {
        return $this->one(array_map(
            fn (Announcement $a) => [
                ...$a->only('id', 'title', 'link_url', 'type', 'closable', 'starts_at', 'ends_at'),
                'message'      => $a->messageText(),
                'message_html' => $a->messageHtml(),
            ],
            $this->announcements->visibleFor($request)
        ));
    }

    public function dismiss(Request $request, int $id)
    {
        $this->announcements->dismiss($request, Announcement::live()->findOrFail($id));

        return $this->done('Closed.');
    }
}
