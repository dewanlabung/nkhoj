<?php

namespace App\Domains\Events\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Domains\Blog\Concerns\SyncsTags;
use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Events\Models\EventCategory;
use App\Models\Core\Widget;
use App\Models\MediaContent\Event;
use App\Models\MediaContent\EventAttendee;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    use SavesOptimizedThumbnail;
    use SyncsTags;
    public function index(Request $request)
    {
        $tab      = $request->query('tab', 'upcoming');
        $category = $request->query('category');
        $type     = $request->query('type');
        $search   = $request->query('q');

        $query = Event::where('is_published', true)->visibleTo(auth()->user())->with('organizer');

        if ($search) {
            $query->where('title', 'like', "%{$search}%");
        }
        if ($category) {
            $query->where('category', $category);
        }
        if ($type) {
            $query->where('event_type', $type);
        }

        $query = match($tab) {
            'past'     => $query->where('starts_at', '<', now())->latest('starts_at'),
            'featured' => $query->where('is_featured', true)->orderBy('starts_at'),
            default    => $query->where('starts_at', '>=', now())->orderBy('starts_at'),
        };

        $events   = $query->paginate(12)->withQueryString();
        $featured = Event::where('is_published', true)->where('is_featured', true)->visibleTo(auth()->user())
                         ->where('starts_at', '>=', now())->orderBy('starts_at')->limit(3)->get();

        $categories = EventCategory::active()->pluck('name')->all();
        $types      = ['in-person', 'online', 'hybrid'];

        $trendingEvents = Event::where('is_published', true)->visibleTo(auth()->user())
            ->where('starts_at', '>=', now())
            ->orderByRaw('(going_count + interested_count) desc')
            ->limit(5)
            ->get()
            ->filter(fn ($e) => ($e->going_count + $e->interested_count) > 0)
            ->values();

        return view('events.index', compact('events', 'featured', 'tab', 'category', 'type', 'categories', 'types', 'search', 'trendingEvents'));
    }

    public function show(string $slug)
    {
        $event     = Event::where('slug', $slug)->where('is_published', true)->with(['organizer', 'topic'])->firstOrFail();
        abort_unless($event->isVisibleTo(auth()->user()), 404);
        $isGoing   = auth()->check() && $event->isAttendingBy(auth()->user(), 'going');
        $interested = auth()->check() && $event->isAttendingBy(auth()->user(), 'interested');
        $related   = Event::where('is_published', true)->visibleTo(auth()->user())
            ->where('id', '!=', $event->id)
            ->where(fn($q) => $q->where('category', $event->category)->orWhere('event_type', $event->event_type))
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')->limit(4)->get();

        $customFields = CustomFieldValues::forDisplay($event, 'event');

        $sidebarWidgets = Widget::forPosition('sidebar')->merge(Widget::forPosition('event_sidebar'));
        $widgetData = Widget::dataFor($sidebarWidgets);

        return view('events.show', compact('event', 'isGoing', 'interested', 'related', 'customFields', 'sidebarWidgets', 'widgetData'));
    }

    public function create(Request $request)
    {
        \App\Support\PostFormats::require('event');
        $categories = EventCategory::active()->get();
        $customFields = CustomField::activeFor('event')->where('show_in_registration', true)->values();
        $topics = Topic::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));

        $samaj = null;
        if ($request->filled('samaj')) {
            $samaj = \App\Domains\Samaj\Models\Samaj::where('slug', $request->samaj)->first();
            if ($samaj && (!$samaj->module_events || !$samaj->canPost(auth()->user()))) {
                $samaj = null;
            }
        }

        return view('events.create', compact('categories', 'customFields', 'topics', 'samaj'));
    }

    /** @throws ValidationException */
    private function guardTopicChoice(int $topicId): void
    {
        $topic = Topic::find($topicId);
        if (!$topic || !$topic->is_active) {
            throw ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
        }
        if (!$topic->canBePostedToBy(auth()->user())) {
            throw ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can post in ' . $topic->name_en . '.']);
        }
        if (!$topic->allowsPostType('event')) {
            throw ValidationException::withMessages(['category_id' => $topic->name_en . ' doesn\'t accept events.']);
        }
    }

    public function store(Request $request)
    {
        \App\Support\PostFormats::require('event');
        $data = $request->validate([
            'title'            => 'required|string|max:200',
            'description'      => 'nullable|string|max:5000',
            'category'         => 'nullable|string|max:100',
            'category_id'      => 'nullable|exists:categories,id',
            'event_type'       => 'required|in:in-person,online,hybrid',
            'starts_at'        => 'required|date',
            'ends_at'          => 'nullable|date|after:starts_at',
            'venue'            => 'nullable|string|max:200',
            'location'         => 'nullable|string|max:300',
            'organizer'        => 'nullable|string|max:200',
            'registration_url' => 'nullable|url|max:500',
            'ticket_price'     => 'nullable|numeric|min:0',
            'thumbnail'        => 'nullable|image|max:4096',
            'tags'             => 'nullable|string',
            'samaj_id'         => 'nullable|exists:samajs,id',
        ]);

        if (!empty($data['category_id'])) {
            $this->guardTopicChoice((int) $data['category_id']);
        }

        // A samaj_id is only honored when the Samaj actually allows Events and the
        // organizer is an approved member of it (same rule as Q&A/Articles).
        $samaj = null;
        if (!empty($data['samaj_id'])) {
            $samaj = \App\Domains\Samaj\Models\Samaj::find($data['samaj_id']);
            abort_if($samaj && (!$samaj->module_events || !$samaj->canPost(auth()->user())), 403, 'You must be an approved member to post an event in this Samaj.');
        }

        // Custom fields are checked before the event is created, so a bad value never
        // leaves a half-created event behind.
        $customFieldInput = $request->input('custom_fields', []);
        $customFieldErrors = CustomFieldValues::validationErrors('event', $customFieldInput);
        if ($customFieldErrors) {
            throw ValidationException::withMessages($customFieldErrors);
        }

        $slug = Str::slug($data['title']);
        $base = $slug ?: 'event'; $i = 1;
        while (Event::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $thumbnailUrl = null;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'events');
        }

        $event = DB::transaction(function () use ($data, $slug, $thumbnailUrl, $customFieldInput, $samaj) {
            $event = Event::create([
                'uuid'             => Str::uuid(),
                'user_id'          => auth()->id(),
                'samaj_id'         => $samaj?->id,
                'title'            => $data['title'],
                'slug'             => $slug,
                'description'      => $data['description'] ?? null,
                'category'         => $data['category'] ?? null,
                'category_id'      => $data['category_id'] ?? null,
                'event_type'       => $data['event_type'],
                'starts_at'        => $data['starts_at'],
                'ends_at'          => $data['ends_at'] ?? null,
                'venue'            => $data['venue'] ?? null,
                'location'         => $data['location'] ?? null,
                'organizer'        => $data['organizer'] ?? auth()->user()->name,
                'registration_url' => $data['registration_url'] ?? null,
                'ticket_price'     => $data['ticket_price'] ?? null,
                'thumbnail_url'    => $thumbnailUrl,
            ]);

            CustomFieldValues::apply($event, 'event', $customFieldInput);

            return $event;
        });

        $this->syncTagsOnto($event, $data['tags'] ?? '', (string) ($data['description'] ?? ''));

        return redirect("/events/{$event->slug}")->with('success', 'Event created!');
    }

    public function edit(Event $event)
    {
        abort_unless(auth()->id() === $event->user_id, 403);

        $categories = EventCategory::active()->get();
        $customFields = CustomField::activeFor('event')->where('show_in_registration', true)->values();
        $topics = Topic::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));
        $currentTags = $event->tags->pluck('name_en')->all();

        return view('events.edit', compact('event', 'categories', 'customFields', 'topics', 'currentTags'));
    }

    public function update(Request $request, Event $event)
    {
        abort_unless(auth()->id() === $event->user_id, 403);

        $data = $request->validate([
            'title'            => 'required|string|max:200',
            'description'      => 'nullable|string|max:5000',
            'category'         => 'nullable|string|max:100',
            'category_id'      => 'nullable|exists:categories,id',
            'event_type'       => 'required|in:in-person,online,hybrid',
            'starts_at'        => 'required|date',
            'ends_at'          => 'nullable|date|after:starts_at',
            'venue'            => 'nullable|string|max:200',
            'location'         => 'nullable|string|max:300',
            'organizer'        => 'nullable|string|max:200',
            'registration_url' => 'nullable|url|max:500',
            'ticket_price'     => 'nullable|numeric|min:0',
            'thumbnail'        => 'nullable|image|max:4096',
            'tags'             => 'nullable|string',
        ]);

        if (!empty($data['category_id']) && (int) $data['category_id'] !== $event->category_id) {
            $this->guardTopicChoice((int) $data['category_id']);
        }

        $customFieldInput = $request->input('custom_fields', []);
        $customFieldErrors = CustomFieldValues::validationErrors('event', $customFieldInput);
        if ($customFieldErrors) {
            throw ValidationException::withMessages($customFieldErrors);
        }

        $thumbnailUrl = $event->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'events');
        }

        $event->update([
            'title'            => $data['title'],
            'description'      => $data['description'] ?? null,
            'category'         => $data['category'] ?? null,
            'category_id'      => $data['category_id'] ?? null,
            'event_type'       => $data['event_type'],
            'starts_at'        => $data['starts_at'],
            'ends_at'          => $data['ends_at'] ?? null,
            'venue'            => $data['venue'] ?? null,
            'location'         => $data['location'] ?? null,
            'organizer'        => $data['organizer'] ?? $event->organizer,
            'registration_url' => $data['registration_url'] ?? null,
            'ticket_price'     => $data['ticket_price'] ?? null,
            'thumbnail_url'    => $thumbnailUrl,
        ]);

        CustomFieldValues::apply($event, 'event', $customFieldInput);

        $this->syncTagsOnto($event, $data['tags'] ?? '', $data['title'] . "\n" . ($data['description'] ?? ''));

        return redirect("/events/{$event->slug}")->with('success', 'Event updated!');
    }

    public function destroy(Event $event)
    {
        abort_unless(auth()->id() === $event->user_id, 403);
        $event->delete();
        return redirect('/events')->with('success', 'Event deleted.');
    }

    public function exportAttendees(Event $event)
    {
        abort_unless(auth()->id() === $event->user_id, 403);

        $attendees = EventAttendee::where('event_id', $event->id)
            ->with('user:id,name,email')
            ->orderBy('created_at')
            ->get();

        $filename = 'attendees-' . $event->slug . '-' . now()->format('Ymd') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($attendees) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Status', 'Registered At']);
            foreach ($attendees as $a) {
                fputcsv($out, [
                    $a->user->name ?? 'Unknown',
                    $a->user->email ?? '',
                    $a->status,
                    $a->created_at->toDateTimeString(),
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function attend(Event $event, Request $request)
    {
        $userId = auth()->id();
        $status = $request->input('status', 'going');

        $existing = EventAttendee::where('event_id', $event->id)->where('user_id', $userId)->first();

        if ($existing && $existing->status === $status) {
            $existing->delete();
            $col = $status === 'going' ? 'going_count' : 'interested_count';
            $event->decrement($col);
            $attending = false;
        } else {
            if ($existing) {
                $oldCol = $existing->status === 'going' ? 'going_count' : 'interested_count';
                $event->decrement($oldCol);
                $existing->update(['status' => $status]);
            } else {
                EventAttendee::create(['event_id' => $event->id, 'user_id' => $userId, 'status' => $status]);
            }
            $col = $status === 'going' ? 'going_count' : 'interested_count';
            $event->increment($col);
            $attending = true;
        }

        if (!$request->wantsJson()) {
            return back()->with('success', $attending ? "Marked as {$status}." : 'RSVP removed.');
        }

        return response()->json([
            'attending'        => $attending,
            'status'           => $status,
            'going_count'      => $event->fresh()->going_count,
            'interested_count' => $event->fresh()->interested_count,
        ]);
    }
}
