@extends('layouts.app')
@section('title', 'My Wallet — नखोज')
@section('content')
<div class="space-y-6">

    {{-- Balance card --}}
    <div class="bg-gradient-to-br from-brand-500 to-brand-700 rounded-2xl p-6 text-white shadow-lg">
        <p class="text-sm font-semibold opacity-80 mb-1">Coin Balance</p>
        <div class="flex items-end gap-3">
            <span class="text-5xl font-bold">{{ number_format($wallet->coins) }}</span>
            <span class="text-2xl mb-1">🪙</span>
        </div>
        <p class="text-xs opacity-70 mt-2">Use coins to send virtual gifts to creators you love</p>
    </div>

    @if($inviteUrl)
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-5" x-data="{ copied: false,
        async share() {
            const url = @js($inviteUrl);
            if (navigator.share) { try { await navigator.share({ url }); return; } catch (e) { if (e.name === 'AbortError') return; } }
            try { await navigator.clipboard.writeText(url); this.copied = true; } catch (e) { window.prompt('Copy your invite link', url); }
        } }">
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-1">Invite friends</h2>
        <p class="text-sm text-gray-500 mb-3">You get <strong>{{ $rules['referral']['coins'] }}</strong> coins and your friend gets <strong>{{ $rules['welcome']['coins'] }}</strong>, once they are a day old on the site and have posted, commented, asked or answered something.</p>
        <div class="flex flex-wrap gap-2">
            <input readonly value="{{ $inviteUrl }}" aria-label="Your invite link" onfocus="this.select()" class="flex-1 min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-sm">
            <button type="button" @click="share()" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold"><span x-text="copied ? 'Copied' : 'Share'">Share</span></button>
        </div>
        @if($invites->isNotEmpty())
        <ul class="mt-3 border-t border-gray-100 dark:border-gray-700 pt-2">
            @foreach($invites as $invite)
            <li class="flex justify-between gap-2 py-1 text-sm text-gray-600 dark:text-gray-300">
                <span class="truncate">{{ $invite->name }}</span>
                <span class="whitespace-nowrap text-xs font-semibold">{{ ['pending' => 'Waiting for activity', 'review' => 'Being checked', 'rewarded' => '+' . $invite->coins_paid . ' coins', 'rejected' => 'Not counted', 'revoked' => 'Removed'][$invite->status] ?? $invite->status }}</span>
            </li>
            @endforeach
        </ul>
        @endif
    </div>
    @endif

    {{-- Earning --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-5">
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-3">How to earn coins</h2>
        @foreach(collect($rules)->where('coins', '>', 0) as $rule)
        <div class="flex justify-between gap-3 py-1.5 text-sm text-gray-700 dark:text-gray-300">
            <span>{{ $rule['label'] }}</span>
            <span class="whitespace-nowrap"><strong class="text-brand-500">+{{ $rule['coins'] }}</strong> · up to {{ $rule['daily'] }} a day</span>
        </div>
        @endforeach
        <p class="text-xs text-gray-400 mt-2">Your activity also earns <a href="/badges" class="text-brand-600 font-semibold">badges</a> automatically.</p>
        @if($earnings->isNotEmpty())
        <div class="mt-3 border-t border-gray-100 dark:border-gray-700 pt-3">
            @foreach($earnings as $e)
            <div class="flex justify-between text-xs text-gray-500 py-0.5">
                <span>{{ $rules[$e->reason]['label'] ?? $e->reason }} · {{ \Carbon\Carbon::parse($e->created_at)->diffForHumans() }}</span>
                <span class="font-bold">+{{ $e->coins }}</span>
            </div>
            @endforeach
        </div>
        @endif
    </div>

    {{-- Withdraw: not built yet --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-5 text-center">
        <button type="button" disabled class="px-6 py-2.5 rounded-lg bg-gray-200 dark:bg-gray-700 text-gray-500 text-sm font-semibold cursor-not-allowed">Withdraw — coming soon</button>
        <p class="text-xs text-gray-400 mt-2">Withdrawals are still being developed. Coins have no cash value for now.</p>
    </div>

    {{-- Gift types reference --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-5">
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-4">Gift Types</h2>
        <div class="grid grid-cols-3 sm:grid-cols-5 gap-3 text-center">
            @foreach(\App\Models\Memberships\VirtualGift::$types as $key => $type)
            <div class="py-3 rounded-xl bg-gray-50 dark:bg-gray-700">
                <div class="text-3xl mb-1">{{ $type['emoji'] }}</div>
                <div class="text-xs font-semibold text-gray-700 dark:text-gray-300">{{ $type['label'] }}</div>
                <div class="text-xs text-brand-500 font-bold">{{ $type['coins'] }} 🪙</div>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Gift history --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-5">
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-4">Gift History</h2>

        @if($sent->count() || $received->count())
        <div class="space-y-2" x-data="{tab:'received'}">
            <div class="flex gap-2 mb-4">
                <button @click="tab='received'" :class="tab==='received' ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300'"
                        class="px-4 py-1.5 text-sm font-semibold rounded-lg transition-colors">
                    Received ({{ $received->count() }})
                </button>
                <button @click="tab='sent'" :class="tab==='sent' ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300'"
                        class="px-4 py-1.5 text-sm font-semibold rounded-lg transition-colors">
                    Sent ({{ $sent->count() }})
                </button>
            </div>

            <div x-show="tab==='received'" class="space-y-2">
                @forelse($received as $gift)
                <div class="flex items-center gap-3 py-2">
                    <span class="text-2xl">{{ \App\Models\Memberships\VirtualGift::$types[$gift->gift_type]['emoji'] ?? '🎁' }}</span>
                    <div class="flex-1">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $gift->sender->name }}</p>
                        <p class="text-xs text-gray-400">{{ $gift->created_at->diffForHumans() }}</p>
                    </div>
                    <span class="text-sm font-bold text-brand-500">+{{ $gift->coins }} 🪙</span>
                </div>
                @empty
                <p class="text-sm text-gray-400 text-center py-4">No gifts received yet.</p>
                @endforelse
            </div>

            <div x-show="tab==='sent'" x-cloak class="space-y-2">
                @forelse($sent as $gift)
                <div class="flex items-center gap-3 py-2">
                    <span class="text-2xl">{{ \App\Models\Memberships\VirtualGift::$types[$gift->gift_type]['emoji'] ?? '🎁' }}</span>
                    <div class="flex-1">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">To {{ $gift->recipient->name }}</p>
                        <p class="text-xs text-gray-400">{{ $gift->created_at->diffForHumans() }}</p>
                    </div>
                    <span class="text-sm font-bold text-red-500">-{{ $gift->coins }} 🪙</span>
                </div>
                @empty
                <p class="text-sm text-gray-400 text-center py-4">No gifts sent yet.</p>
                @endforelse
            </div>
        </div>
        @else
        <p class="text-sm text-gray-400 text-center py-8">No gift activity yet. Send a gift to your favourite creator!</p>
        @endif
    </div>
</div>
@endsection
