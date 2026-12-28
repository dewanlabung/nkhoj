<?php

namespace App\Domains\GovInfo\Http\Controllers;

use App\Domains\GovInfo\Models\GovActivityLog;
use App\Domains\GovInfo\Models\InformationSource;
use App\Domains\GovInfo\Rules\SafeSourceUrl;
use App\Http\Controllers\Controller;
use App\Models\Blog\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin → Government sources. Administrators only. */
class SourceAdminController extends Controller
{
    private function allow(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
    }

    public function index(Request $request)
    {
        $this->allow();
        $q = trim((string) $request->query('q'));
        $like = '%' . addcslashes($q, '%_\\') . '%';

        return view('admin.gov-sources.index', [
            'q' => $q,
            'sources' => InformationSource::query()
                ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name_en', 'like', $like)->orWhere('name_ko', 'like', $like)))
                ->when($request->query('category'), fn ($w, $v) => $w->where('category', $v))
                ->when($request->query('adapter'), fn ($w, $v) => $w->where('adapter', $v))
                ->when(in_array($request->query('status'), ['on', 'off'], true), fn ($w) => $w->where('enabled', $request->query('status') === 'on'))
                ->when($request->query('status') === 'failing', fn ($w) => $w->whereNotNull('last_error'))
                ->orderByDesc('enabled')->orderBy('priority')->orderBy('name_en')
                ->paginate(20)->withQueryString(),
            'stats' => [
                'Sources' => InformationSource::count(),
                'Switched on' => InformationSource::where('enabled', true)->count(),
                'Failing' => InformationSource::whereNotNull('last_error')->count(),
            ],
            'activity' => GovActivityLog::with('user')->latest('id')->limit(10)->get(),
        ]);
    }

    public function create()
    {
        $this->allow();

        return $this->form(new InformationSource(['adapter' => 'rss', 'publishing_mode' => 'manual', 'poll_minutes' => 60, 'priority' => 3, 'category' => 'government_policy']));
    }

    public function edit(int $id)
    {
        $this->allow();

        return $this->form(InformationSource::findOrFail($id));
    }

    private function form(InformationSource $source)
    {
        return view('admin.gov-sources.form', [
            'source' => $source,
            'categories' => Category::orderBy('name_en')->get(['id', 'name_en']),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow();
        $data = $this->validated($request);

        $base = Str::slug($data['name_en'] ?? '') ?: 'source';
        for ($key = $base, $n = 2; InformationSource::withTrashed()->where('key', $key)->exists(); $n++) {
            $key = "$base-$n";
        }
        $source = InformationSource::create($data + ['key' => $key, 'enabled' => false, 'verification_status' => 'unverified']);
        GovActivityLog::record('created', $source);

        return redirect('/admin/gov-sources')->with('success', 'Source added. It is switched off until you turn it on.');
    }

    public function update(Request $request, int $id)
    {
        $this->allow();
        $source = InformationSource::findOrFail($id);
        $source->fill($this->validated($request));

        // A new address or type has not been tested, and may not be able to stay on.
        if ($source->isDirty(['endpoint_url', 'adapter'])) {
            $source->verification_status = 'unverified';
            $source->enabled = $source->enabled && !$source->enableProblem();
        }
        $changes = [];
        foreach ($source->getDirty() as $field => $new) {
            $changes[$field] = [$source->getRawOriginal($field), $new];
        }
        if ($changes) {
            $source->save();
            GovActivityLog::record('updated', $source, $changes);
        }

        return redirect('/admin/gov-sources')->with('success', 'Source saved.');
    }

    public function toggle(int $id)
    {
        $this->allow();
        $source = InformationSource::findOrFail($id);

        if (!$source->enabled && ($problem = $source->enableProblem())) {
            return back()->with('error', $problem);
        }
        $source->update(['enabled' => !$source->enabled]);
        GovActivityLog::record($source->enabled ? 'enabled' : 'disabled', $source);

        return back()->with('success', $source->displayName() . ($source->enabled ? ' switched on.' : ' switched off.'));
    }

    public function destroy(int $id)
    {
        $this->allow();
        $source = InformationSource::findOrFail($id);
        $source->forceFill(['enabled' => false])->save();
        $source->delete();
        GovActivityLog::record('deleted', $source);

        return redirect('/admin/gov-sources')->with('success', $source->displayName() . ' deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name_ko'         => 'required|string|max:200',
            'name_en'         => 'nullable|string|max:200',
            'category'        => ['required', Rule::in(array_keys(InformationSource::CATEGORIES))],
            'category_id'     => 'nullable|integer|exists:categories,id',
            'source_url'      => ['required', 'string', 'max:500', new SafeSourceUrl],
            'endpoint_url'    => ['nullable', 'string', 'max:500', new SafeSourceUrl],
            'adapter'         => ['required', Rule::in(array_keys(InformationSource::ADAPTERS))],
            'publishing_mode' => ['required', Rule::in(array_keys(InformationSource::MODES))],
            'poll_minutes'    => 'required|integer|min:15|max:10080',
            'priority'        => 'required|integer|min:1|max:5',
            'keywords'        => 'nullable|string|max:2000',
            'notes'           => 'nullable|string|max:2000',
        ]);

        if ($data['publishing_mode'] === 'auto' && !in_array($data['category'], InformationSource::AUTO_CATEGORIES, true)) {
            throw ValidationException::withMessages(['publishing_mode' => 'This category always needs a person to approve before publishing.']);
        }
        $data['keywords'] = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\n]+/u', $data['keywords'] ?? '')))));
        foreach (['name_en', 'category_id', 'endpoint_url', 'notes'] as $optional) {
            $data[$optional] = $data[$optional] ?? null;
        }

        return $data;
    }
}
