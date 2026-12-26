<?php

namespace App\Domains\Announcement\Http\Controllers;

use App\Domains\Announcement\Models\Announcement;
use App\Domains\Announcement\Services\AnnouncementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcements) {}

    /** POST /announcements/{announcement}/dismiss */
    public function dismiss(Request $request, Announcement $announcement): JsonResponse
    {
        $cookie = $this->announcements->dismiss($request, $announcement);

        $response = response()->json(['ok' => true]);
        return $cookie ? $response->withCookie($cookie) : $response;
    }
}
