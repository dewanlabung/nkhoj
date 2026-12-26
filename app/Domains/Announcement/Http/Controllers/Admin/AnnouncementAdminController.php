<?php

namespace App\Domains\Announcement\Http\Controllers\Admin;

use App\Domains\Announcement\Models\Announcement;
use App\Domains\Announcement\Services\AnnouncementService;
use App\Domains\Admin\Http\Controllers\BaseAdminController;
use App\Support\SafeHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AnnouncementAdminController extends BaseAdminController
{
    public function __construct(private AnnouncementService $service) {}

    public function index(Request $request)
    {
        $this->requireAdmin();

        $now = now();
        $search = trim((string) $request->query('q'));
        $perPage = in_array((int) $request->query('per_page'), [10, 25, 50], true) ? (int) $request->query('per_page') : 10;
        $sort = (string) $request->query('sort');
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query = Announcement::query()->when($search !== '', function ($q) use ($search) {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('title', 'like', $like)->orWhere('message', 'like', $like));
        });

        match ($sort) {
            'name', 'type', 'audience' => $query->orderBy($sort, $dir),
            'schedule' => $query->orderBy('starts_at', $dir),
            'status' => $query->orderByRaw('CASE WHEN starts_at > ? THEN 2 WHEN ends_at < ? THEN 3 ELSE 1 END ' . $dir, [$now, $now]),
            default => $query->orderBy('starts_at', 'desc'),
        };

        return view('admin.announcements.index', [
            'items' => $query->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'search' => $search, 'perPage' => $perPage, 'sort' => $sort, 'dir' => $dir,
            'stats' => [
                'total'     => Announcement::count(),
                'active'    => Announcement::live()->count(),
                'scheduled' => Announcement::where('starts_at', '>', $now)->count(),
                'expired'   => Announcement::where('ends_at', '<', $now)->count(),
            ],
        ]);
    }

    public function create()
    {
        $this->requireAdmin();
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
        $this->requireAdmin();
        $item = $this->service->save(new Announcement(), $this->validated($request));
        return redirect('/admin/announcements')->with('success', "Announcement #{$item->id} saved.");
    }

    public function edit(Announcement $announcement)
    {
        $this->requireAdmin();
        return view('admin.announcements.form', ['item' => $announcement]);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->requireAdmin();
        $this->service->save($announcement, $this->validated($request));
        return redirect('/admin/announcements')->with('success', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $this->requireAdmin();
        $announcement->delete();
        $this->service->flush();
        return redirect('/admin/announcements')->with('success', 'Announcement deleted.');
    }

    /** GET /admin/announcements/settings */
    public function settings()
    {
        $this->requireAdmin();
        return view('admin.announcements.settings', ['cfg' => $this->service->settings()]);
    }

    /** PUT /admin/announcements/settings */
    public function saveSettings(Request $request): RedirectResponse
    {
        $this->requireAdmin();
        $this->service->saveSettings($request->all());
        return back()->with('success', 'Announcement settings saved.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                 => 'required|string|max:120',
            'title'                => 'nullable|string|max:150',
            'message'              => 'required|string|max:5000',
            'link_url'             => 'nullable|url:http,https|max:500',
            'type'                 => 'required|in:info,success,warning,danger',
            'audience'             => 'required|in:everyone,visitors,members,admins',
            'starts_at'            => 'required|date',
            'ends_at'              => 'required|date|after:starts_at',
            'notification_message' => 'nullable|string|max:255',
        ]);
        $data['message'] = SafeHtml::clean($data['message']);
        if (SafeHtml::text($data['message']) === '' && !str_contains($data['message'], '<img ')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['message' => 'Write a message.']);
        }
        $data['closable'] = $request->boolean('closable');
        $data['send_notification'] = $request->boolean('send_notification');
        if ($data['send_notification'] && $data['audience'] === 'visitors') {
            throw \Illuminate\Validation\ValidationException::withMessages(['send_notification' => 'Notifications cannot be sent to visitors.']);
        }
        return $data;
    }
}
