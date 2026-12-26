@auth
<form method="POST" action="/hashtags/{{ $tag->id }}/follow" class="flex-shrink-0">
    @csrf
    <button class="px-3 py-1.5 rounded-full text-xs font-bold {{ $following ? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' : 'bg-brand-500 text-white' }}">{{ $following ? '✓ Following' : '+ Follow' }}</button>
</form>
@else
<a href="/login" class="px-3 py-1.5 rounded-full text-xs font-bold bg-brand-500 text-white flex-shrink-0">+ Follow</a>
@endauth
