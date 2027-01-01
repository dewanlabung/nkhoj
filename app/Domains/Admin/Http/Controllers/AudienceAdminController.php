<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Core\Services\AudienceVisibility;
use App\Domains\Blog\Models\Post;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin override of the same per-type visibility columns AudienceController lets owners set. */
class AudienceAdminController extends BaseAdminController
{
    private const COLUMNS = [
        'post' => 'audience',
        'user' => 'email_visibility',
        'user-last-seen' => 'last_seen_visibility',
    ];

    private const MODELS = [
        'post' => Post::class,
        'user' => User::class,
        'user-last-seen' => User::class,
    ];

    public function update(Request $request, string $type, int $id)
    {
        $this->requireAdmin();

        abort_unless(array_key_exists($type, self::MODELS), 404);

        $request->validate([
            'visibility' => ['required', Rule::in(AudienceVisibility::OPTIONS)],
        ]);

        $model = self::MODELS[$type]::findOrFail($id);
        $model->update([self::COLUMNS[$type] => $request->input('visibility')]);

        return back()->with('success', ucfirst($type) . ' privacy setting updated.');
    }
}
