@extends('layouts.app')
@section('title', 'सूचनाहरू — nkhoj')

@section('content')
<a href="/account/notifications" class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-100 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-3 text-sm font-semibold text-gray-700 dark:text-gray-200">
    <span>Get alerts on your phone or computer</span><span aria-hidden="true">→</span>
</a>
<div class="max-w-2xl mx-auto">
    <h1 class="text-2xl font-bold text-gray-900 mb-6 font-nepali flex items-center gap-2">
        🔔 सूचनाहरू
    </h1>

    @if($notifications->count())
    <div class="space-y-3">
        @foreach($notifications as $n)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-4 flex items-start gap-4 {{ $n->read_at ? 'opacity-70' : '' }}">
            <div class="text-2xl flex-shrink-0">
                @if($n->type === 'comment') 💬
                @elseif($n->type === 'badge') 🏅
                @elseif($n->type === 'hashtags') #️⃣
                @elseif($n->type === 'follow') 👥
                @elseif($n->type === 'new_post') 📰
                @elseif($n->type === 'reaction') ❤️
                @elseif($n->type === 'bookmark') 🔖
                @elseif($n->type === 'page_admin_invite') 🛡️
                @elseif($n->type === 'page_message') ✉️
                @elseif($n->type === 'announcement') 📢
                @elseif($n->type === 'samaj_post_pending') 🕓
                @elseif($n->type === 'samaj_digest') 📋
                @elseif($n->type === 'samaj_aid_response') 🤝
                @elseif($n->type === 'samaj_buddy_assigned') 👋
                @elseif($n->type === 'samaj_welcome') 🎉
                @elseif($n->type === 'samaj_resource_approved') 📇
                @elseif($n->type === 'samaj_aid_escalated') 🚩
                @else 🔔
                @endif
            </div>
            <div class="flex-1 min-w-0">
                @if($n->type === 'comment')
                <p class="text-sm text-gray-800 font-nepali">
                    <strong>{{ $n->data['commenter'] ?? 'कसैले' }}</strong> ले तपाईंको
                    <a href="/posts/{{ $n->data['post_slug'] ?? '#' }}" class="text-brand-600 hover:underline">{{ $n->data['post_title'] ?? 'लेख' }}</a>
                    मा टिप्पणी गर्नुभयो।
                </p>
                @if(!empty($n->data['excerpt']))
                <p class="text-xs text-gray-400 mt-1 italic">"{{ $n->data['excerpt'] }}"</p>
                @endif
                @elseif($n->type === 'hashtags')
                <p class="text-sm text-gray-800"><a href="/hashtags" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'New posts in your hashtags.' }}</a></p>
                @elseif($n->type === 'page_message')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/pages/messages' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'You have a new page message.' }}</a></p>
                @elseif($n->type === 'announcement')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'New announcement.' }}</a></p>
                @elseif($n->type === 'samaj_post_pending')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'A post is awaiting approval.' }}</a></p>
                @elseif($n->type === 'samaj_digest')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'Weekly update from your Samaj.' }}</a></p>
                @elseif($n->type === 'samaj_aid_response')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'Someone responded to your aid board post.' }}</a></p>
                @elseif($n->type === 'samaj_buddy_assigned')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'You have a new welcome buddy match.' }}</a></p>
                @elseif($n->type === 'samaj_welcome')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'Welcome to your new Samaj.' }}</a></p>
                @elseif($n->type === 'samaj_resource_approved')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'Your resource submission was approved.' }}</a></p>
                @elseif($n->type === 'samaj_aid_escalated')
                <p class="text-sm text-gray-800"><a href="{{ $n->data['url'] ?? '/' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'An aid-board request has gone unanswered.' }}</a></p>
                @elseif($n->type === 'badge')
                <p class="text-sm text-gray-800">
                    <a href="{{ $n->data['url'] ?? '/badges' }}" class="text-brand-600 hover:underline">{{ $n->data['message'] ?? 'You have a badge update.' }}</a>
                </p>
                @elseif($n->type === 'follow')
                <p class="text-sm text-gray-800 font-nepali">
                    <a href="/profile/{{ $n->data['username'] ?? '#' }}" class="text-brand-600 hover:underline">{{ $n->data['follower'] ?? 'कसैले' }}</a>
                    ले तपाईंलाई फलो गर्नुभयो।
                </p>
                @elseif($n->type === 'new_post')
                <p class="text-sm text-gray-800 font-nepali">
                    <a href="/profile/{{ $n->data['author_username'] ?? '#' }}" class="text-brand-600 hover:underline">{{ $n->data['author_name'] ?? 'कसैले' }}</a>
                    ले नयाँ लेख प्रकाशन गर्नुभयो:
                    <a href="/posts/{{ $n->data['post_slug'] ?? '#' }}" class="text-brand-600 hover:underline font-medium">{{ $n->data['post_title'] ?? '' }}</a>
                </p>
                @elseif($n->type === 'page_admin_invite')
                <p class="text-sm text-gray-800 font-nepali">
                    <strong>{{ $n->data['inviter'] ?? 'कसैले' }}</strong> ले तपाईंलाई
                    <a href="/pages/{{ $n->data['page_slug'] ?? '#' }}" class="text-brand-600 hover:underline font-semibold">{{ $n->data['page_name'] ?? 'एउटा पेज' }}</a>
                    मा <strong>{{ $n->data['role'] ?? 'admin' }}</strong> को रूपमा आमन्त्रण गर्नुभयो।
                </p>
                @if(empty($n->data['accepted']))
                <form method="POST" action="{{ $n->data['accept_url'] ?? '#' }}" class="mt-2">
                    @csrf
                    <button type="submit" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg transition">
                        Accept Invite
                    </button>
                </form>
                @else
                <p class="text-xs text-green-600 mt-1 font-medium">✓ Accepted</p>
                @endif
                @else
                <p class="text-sm text-gray-800">{{ json_encode($n->data) }}</p>
                @endif
                <p class="text-xs text-gray-400 mt-1.5">{{ $n->created_at->diffForHumans() }}</p>
            </div>
            @if(!$n->read_at)
            <div class="w-2 h-2 bg-brand-500 rounded-full flex-shrink-0 mt-1.5"></div>
            @endif
        </div>
        @endforeach
    </div>
    <div class="mt-6">{{ $notifications->links() }}</div>
    @else
    <div class="text-center py-20 text-gray-400">
        <div class="text-5xl mb-4">🔔</div>
        <p class="font-nepali">अहिलेसम्म कुनै सूचना छैन।</p>
    </div>
    @endif
</div>
@endsection
