<?php

namespace App\Domains\Announcement\Http\Controllers\Admin;

use App\Domains\Announcement\Models\Announcement;
use App\Domains\Announcement\Services\AnnouncementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AnnouncementAdminController extends Controller
{
    public function __construct(private AnnouncementService $service)
    {
        // Same rule as the other admin controllers.
        $this->middleware(function ($request, $next) {
            abort_unless(auth()->check() && auth()->user()->isAdmin(), 403, 'Admin access only.');
            return $next($request);
        });
    }

    public function index()
    {
        $items = Announcement::latest('starts_at')->paginate(20);
        return view('admin.announcements.index', ['items' => $items]);
    }

    public function create()
    {
        return view('admin.announcements.form', [
            'item' => new Announcement([
                'type' => 'info', 'audience' => 'everyone',
                'closable' => $this->service->settings()['default_closable'],
                'starts_at' => now(), 'ends_at' => now()->addWeek(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = $this->service->save(new Announcement(), $this->validated($request));
        return redirect('/admin/announcements')->with('status', "Announcement #{$item->id} saved.");
    }

    public function edit(Announcement $announcement)
    {
        return view('admin.announcements.form', ['item' => $announcement]);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->service->save($announcement, $this->validated($request));
        return redirect('/admin/announcements')->with('status', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        $this->service->flush();
        return redirect('/admin/announcements')->with('status', 'Announcement deleted.');
    }

    /** GET /admin/announcements/settings */
    public function settings()
    {
        return view('admin.announcements.settings', ['cfg' => $this->service->settings()]);
    }

    /** PUT /admin/announcements/settings */
    public function saveSettings(Request $request): RedirectResponse
    {
        $this->service->saveSettings($request->all());
        return back()->with('status', 'Announcement settings saved.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                 => 'required|string|max:120',
            'title'                => 'nullable|string|max:150',
            'message'              => 'required|string|max:500',
            'link_url'             => 'nullable|url|max:500',
            'type'                 => 'required|in:info,success,warning,danger',
            'audience'             => 'required|in:everyone,visitors,members,admins',
            'starts_at'            => 'required|date',
            'ends_at'              => 'required|date|after:starts_at',
            'notification_message' => 'nullable|string|max:255',
        ]);
        $data['closable'] = $request->boolean('closable');
        $data['send_notification'] = $request->boolean('send_notification');
        if ($data['send_notification'] && $data['audience'] === 'visitors') {
            abort(422, 'Notifications cannot be sent to visitors.');
        }
        return $data;
    }
}
