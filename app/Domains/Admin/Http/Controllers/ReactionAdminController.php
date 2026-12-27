<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Models\ReactionType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Customization > Reactions: the reaction package people pick from
 * on a post or a comment. Unlike a fixed set, every reaction here can be
 * added, reordered, disabled or deleted — the only rule is that at least
 * one must stay enabled, so the reaction picker is never empty.
 */
class ReactionAdminController extends BaseAdminController
{
    public function index()
    {
        $this->requireAdmin();
        return view('admin.reactions', [
            'reactions' => ReactionType::orderBy('sort_order')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin();
        $data = $this->validated($request);
        $max = ReactionType::max('sort_order') ?? 0;

        ReactionType::create($data + ['sort_order' => $max + 1, 'is_active' => true]);

        return back()->with('success', 'Reaction added.');
    }

    public function update(Request $request, int $id)
    {
        $this->requireAdmin();
        $reaction = ReactionType::findOrFail($id);
        $data = $this->validated($request, $reaction->id);

        $reaction->update($data);

        return back()->with('success', 'Reaction updated.');
    }

    public function toggle(int $id)
    {
        $this->requireAdmin();
        $reaction = ReactionType::findOrFail($id);

        if ($reaction->is_active) {
            $this->guardLastActive($reaction->id, 'disable');
        }

        $reaction->update(['is_active' => !$reaction->is_active]);

        return back()->with('success', $reaction->is_active ? 'Reaction enabled.' : 'Reaction disabled.');
    }

    public function destroy(int $id)
    {
        $this->requireAdmin();
        $reaction = ReactionType::findOrFail($id);

        if ($reaction->is_active) {
            $this->guardLastActive($reaction->id, 'delete');
        }

        $reaction->delete();

        return back()->with('success', 'Reaction deleted. Reactions people already left with it keep their count, shown as an unlabeled emoji.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'key'        => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('reaction_types', 'key')->ignore($ignoreId)],
            'label_en'   => 'required|string|max:60',
            'label_ne'   => 'nullable|string|max:60',
            'emoji'      => 'required|string|max:10',
            'sort_order' => 'nullable|integer|min:0|max:65535',
        ]);
    }

    private function guardLastActive(int $exceptId, string $action): void
    {
        $otherActive = ReactionType::where('is_active', true)->where('id', '!=', $exceptId)->exists();
        if (!$otherActive) {
            throw ValidationException::withMessages([
                'is_active' => "You must keep at least one reaction enabled — can't $action the last one.",
            ]);
        }
    }
}
