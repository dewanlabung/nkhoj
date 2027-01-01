<?php

namespace App\Core\Http\Controllers;

use App\Core\Services\AudienceVisibility;
use App\Domains\Blog\Models\Post;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * One shared, owner-only endpoint for "who can see this" across content
 * types — a plain type => model map, not an Eloquent morph relation. See
 * AudienceVisibility's docblock for why: nkhoj already tried a polymorphic
 * DB relation for Comments/Reactions and reverted it.
 *
 * Each type still owns its own real visibility column; this controller only
 * knows which column that is for each type.
 */
class AudienceController extends Controller
{
    private const COLUMNS = [
        'post' => 'audience',
        'user' => 'email_visibility', // the signed-in user's own profile
        'user-last-seen' => 'last_seen_visibility',
    ];

    private const MODELS = [
        'post' => Post::class,
        'user' => User::class,
        'user-last-seen' => User::class,
    ];

    public function update(Request $request, string $type, int $id)
    {
        abort_unless(array_key_exists($type, self::MODELS), 404);

        $request->validate([
            'visibility' => ['required', Rule::in(AudienceVisibility::OPTIONS)],
        ]);

        $model = self::MODELS[$type]::findOrFail($id);
        $ownerId = $model instanceof User ? $model->id : $model->author_id;

        abort_unless($ownerId === auth()->id(), 403);

        $model->update([self::COLUMNS[$type] => $request->input('visibility')]);

        return back()->with('success', 'Privacy setting updated.');
    }
}
