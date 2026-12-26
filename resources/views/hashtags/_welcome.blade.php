{{-- One-time picker of featured hashtags on the homepage. --}}
@auth
@php
$_h = app(\App\Services\Hashtags::class);
$_mode = $_h->settings()['welcome'];
$_user = auth()->user();
$_tags = collect();
// "New members" are those who joined in the last 14 days.
if ($_mode === 'all' || ($_mode === 'new' && $_user->created_at?->gt(now()->subDays(14)))) {
    if (!\Illuminate\Support\Facades\DB::table('tag_digests')->where('user_id', $_user->id)->whereNotNull('welcomed_at')->exists()) {
        $_tags = \App\Models\Blog\Tag::where('is_featured', true)->where('is_blocked', false)->limit(20)->get();
    }
}
@endphp
@if($_tags->isNotEmpty())
<div class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Pick hashtags">
    <form method="POST" action="/hashtags/welcome" class="bg-white dark:bg-gray-800 rounded-2xl p-5 w-full max-w-md space-y-3 max-h-[80vh] overflow-y-auto">
        @csrf
        <h2 class="text-lg font-bold text-gray-900 dark:text-white">What do you want to read about?</h2>
        <div class="flex flex-wrap gap-2">
            @foreach($_tags as $_tag)
            <label class="cursor-pointer">
                <input type="checkbox" name="tags[]" value="{{ $_tag->id }}" class="peer sr-only">
                <span class="inline-block px-3 py-1.5 rounded-full border border-gray-200 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200 peer-checked:bg-brand-500 peer-checked:text-white peer-focus:ring-2">#{{ $_tag->name }}</span>
            </label>
            @endforeach
        </div>
        <div class="flex gap-2">
            <button class="flex-1 py-2.5 rounded-lg bg-brand-500 text-white font-semibold text-sm">Follow selected</button>
            <button name="tags" value="" class="px-4 py-2.5 rounded-lg text-sm text-gray-500" formnovalidate onclick="this.form.querySelectorAll('input[type=checkbox]').forEach(c => c.checked = false)">Skip</button>
        </div>
    </form>
</div>
@endif
@endauth
