<tr>
    <td class="p-3">
        <div class="flex items-center gap-2 {{ $indent ? 'pl-6' : '' }}">
            @if($indent)<span class="text-gray-300 dark:text-gray-600">↳</span>@endif
            <span class="w-6 h-6 rounded-md flex items-center justify-center text-xs flex-shrink-0"
                style="background: {{ $topic->color ?? '#6366f1' }}22; color: {{ $topic->color ?? '#6366f1' }}">{{ $topic->icon ?: '#' }}</span>
            <div>
                <a href="/admin/topics/{{ $topic->id }}/edit" class="font-semibold text-gray-900 dark:text-white hover:text-brand-600">{{ $topic->name_en }}</a>
                <p class="text-xs text-gray-400">/{{ $topic->slug }}</p>
            </div>
        </div>
    </td>
    <td class="p-3 text-gray-500">{{ $parentName }}</td>
    <td class="p-3">{{ $topic->posts_count }}</td>
    <td class="p-3">{{ $topic->followers_count }}</td>
    <td class="p-3 text-xs">
        <span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700">{{ \App\Domains\Blog\Models\Category::WHO_CAN_POST[$topic->who_can_post] ?? 'Everyone' }}</span>
    </td>
    <td class="p-3">{{ $topic->sort_order }}</td>
    <td class="p-3">
        <form method="POST" action="/admin/topics/{{ $topic->id }}/toggle">
            @csrf
            <button class="text-xs font-semibold px-2 py-0.5 rounded-full border {{ $topic->is_active ? 'border-green-300 text-green-600 bg-green-50 dark:bg-green-900/20 dark:border-green-700 dark:text-green-400' : 'border-gray-200 text-gray-400 bg-gray-50 dark:bg-gray-700' }}">
                {{ $topic->is_active ? 'Enabled' : 'Disabled' }}
            </button>
        </form>
        @if($topic->is_featured)<span class="ml-1 text-xs font-semibold px-2 py-0.5 rounded-full bg-brand-50 dark:bg-brand-900/20 text-brand-600">Featured</span>@endif
    </td>
    <td class="p-3 text-right">
        <a href="/admin/topics/{{ $topic->id }}/edit" class="text-blue-500 hover:underline text-xs font-semibold">Edit</a>
        <form method="POST" action="/admin/topics/{{ $topic->id }}" class="inline" onsubmit="return confirm('Delete \'{{ addslashes($topic->name_en) }}\'? Its posts move to No Topic.')">
            @csrf @method('DELETE')
            <button class="text-red-400 hover:text-red-600 hover:underline text-xs font-semibold ml-2">Delete</button>
        </form>
    </td>
</tr>
