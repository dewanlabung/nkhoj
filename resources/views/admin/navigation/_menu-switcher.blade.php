{{-- Reusable "menus for this position" strip — BeMusic-style: several named menus can exist
     for one position (e.g. a seasonal draft), the first one saved is the one that renders.
     $menus = menus already in this position, $position = the position slug. --}}
<div class="flex flex-wrap items-center gap-2 mb-4">
    @foreach($menus as $i => $menu)
    <div class="flex items-center gap-1 bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-full pl-3 pr-1 py-1 text-sm">
        @if($i === 0)
        <span class="font-semibold text-gray-900 dark:text-white">{{ $menu['name'] }}</span>
        <span class="text-[10px] font-bold px-1.5 py-0.5 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-full">Active</span>
        @else
        <span class="text-gray-500 dark:text-gray-400">{{ $menu['name'] }}</span>
        <form method="POST" action="/admin/navigation/menus/{{ $menu['id'] }}/activate">
            @csrf
            <button class="text-xs font-semibold text-brand-600 hover:underline px-1.5">Make active</button>
        </form>
        @endif
        <details class="relative">
            <summary class="list-none cursor-pointer w-5 h-5 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">⋯</summary>
            <div class="absolute z-10 mt-1 right-0 w-44 bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-xl shadow-lg p-2 space-y-1">
                <form method="POST" action="/admin/navigation/menus/{{ $menu['id'] }}">
                    @csrf @method('PUT')
                    <input type="text" name="name" value="{{ $menu['name'] }}" maxlength="60" required
                        class="w-full text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 mb-1">
                    <button class="w-full text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg px-2 py-1 text-left">Rename</button>
                </form>
                @if(count($menus) > 1)
                <form method="POST" action="/admin/navigation/menus/{{ $menu['id'] }}" onsubmit="return confirm('Delete &quot;{{ $menu['name'] }}&quot;? This cannot be undone.')">
                    @csrf @method('DELETE')
                    <button class="w-full text-xs font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg px-2 py-1 text-left">Delete</button>
                </form>
                @endif
            </div>
        </details>
    </div>
    @endforeach

    <details class="relative">
        <summary class="list-none cursor-pointer text-xs font-semibold text-brand-600 border border-dashed border-brand-300 dark:border-brand-700 rounded-full px-3 py-1.5 hover:bg-brand-50 dark:hover:bg-brand-900/20">+ New menu</summary>
        <div class="absolute z-10 mt-1 bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-xl shadow-lg p-3 w-56">
            <form method="POST" action="/admin/navigation/menus">
                @csrf
                <input type="hidden" name="position" value="{{ $position }}">
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1">Name</label>
                <input type="text" name="name" maxlength="60" required placeholder="e.g. Seasonal menu"
                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 mb-2">
                <p class="text-xs text-gray-400 mb-2">Starts as a copy of the current one; edit it below, then "Make active".</p>
                <button class="w-full py-1.5 bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold rounded-lg">Create</button>
            </form>
        </div>
    </details>
</div>
