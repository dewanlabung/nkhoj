<nav class="flex flex-wrap gap-1 mb-5 text-sm font-semibold">
    @foreach(['Badges' => '', 'Members' => '/members', 'Requests' => '/requests', 'History' => '/history', 'Settings' => '/settings'] as $label => $path)
    @continue($path && auth()->user()->role !== 'admin')
    <a href="/admin/badges{{ $path }}" class="px-3 py-1.5 rounded-lg {{ request()->is('admin/badges' . $path) ? 'bg-indigo-600 text-white' : 'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800' }}">{{ $label }}</a>
    @endforeach
</nav>
@if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm mb-4">{{ $errors->first() }}</p>@endif
