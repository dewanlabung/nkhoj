<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\MediaContent\Event;
use Illuminate\Http\Request;

class EventController extends ContentController
{
    public function index(Request $request)
    {
        $query = Event::where('is_published', true)->visibleTo($request->user())
            ->with('organizer:id,name,username')
            ->select('id', 'title', 'slug', 'description', 'thumbnail_url', 'category', 'event_type', 'starts_at', 'ends_at', 'venue', 'location', 'going_count', 'interested_count', 'user_id');

        if ($s = $request->query('q')) {
            $query->where('title', 'like', "%{$s}%");
        }
        if ($cat = $request->query('category')) {
            $query->where('category', $cat);
        }
        if ($request->query('upcoming', true)) {
            $query->where('starts_at', '>=', now());
        }

        $events = $query->orderBy('starts_at')->paginate(20)->withQueryString();

        return response()->json([
            'data' => $events->items(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'last_page'    => $events->lastPage(),
                'per_page'     => $events->perPage(),
                'total'        => $events->total(),
            ],
        ]);
    }

    public function show(Request $request, string $slug)
    {
        $event = Event::where('slug', $slug)->where('is_published', true)
            ->with('organizer:id,name,username')
            ->firstOrFail();

        abort_unless($event->isVisibleTo($request->user()), 404);

        return response()->json(['data' => $event]);
    }

    public function mine(Request $request)
    {
        return $this->paged(Event::where('user_id', $request->user()->id)->latest('id'));
    }

    public function mineShow(int $id)
    {
        $item = Event::findOrFail($id);
        $this->own($item);

        return $this->one($item);
    }

    public function store(Request $request)
    {
        \App\Support\PostFormats::require('event');
        $data = $this->check($request, true);
        $data['organizer'] ??= $request->user()->name;
        $item = Event::create($data + [
            'uuid'          => \Illuminate\Support\Str::uuid(),
            'user_id'       => $request->user()->id,
            'slug'          => $this->slug('events', $data['title'], 'event'),
            'thumbnail_url' => $this->image('thumbnail', 'events'),
            'is_published'  => true,
        ]);

        return $this->one($item->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $item = Event::findOrFail($id);
        $this->own($item);
        $data = $this->check($request, false);
        if ($url = $this->image('thumbnail', 'events')) {
            $data['thumbnail_url'] = $url;
        }
        $item->update($data);

        return $this->one($item->only('id', 'slug'));
    }

    public function destroy(int $id)
    {
        $item = Event::findOrFail($id);
        $this->own($item);
        $item->delete();

        return $this->done();
    }

    private function check(Request $request, bool $new): array
    {
        $required = $new ? 'required' : 'sometimes|required';

        $data = $request->validate([
            'title'            => "{$required}|string|max:200",
            'event_type'       => "{$required}|in:in-person,online,hybrid",
            'starts_at'        => "{$required}|date",
            'ends_at'          => 'nullable|date|after:starts_at',
            'description'      => 'nullable|string|max:5000',
            'category'         => 'nullable|string|max:100',
            'venue'            => 'nullable|string|max:200',
            'location'         => 'nullable|string|max:300',
            'organizer'        => 'nullable|string|max:200',
            'registration_url' => 'nullable|url|max:500',
            'ticket_price'     => 'nullable|numeric|min:0',
            'thumbnail' => 'nullable|image|max:4096',
        ]);
        unset($data['thumbnail']);

        // Apps send times with their own offset; store them in the site's time zone.
        foreach (['starts_at', 'ends_at'] as $field) {
            if (!empty($data[$field])) {
                $data[$field] = \Carbon\Carbon::parse($data[$field])->setTimezone(config('app.timezone'));
            }
        }

        return $data;
    }
}
