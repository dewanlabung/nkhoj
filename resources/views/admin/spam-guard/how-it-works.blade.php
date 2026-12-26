@extends('layouts.admin')
@section('title', 'AI Spam Guard — How It Works')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">AI Spam Guard <span class="text-xs font-semibold text-gray-400 align-middle">v1.0</span></h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-5">AI checks new content for spam, finds campaigns run from many accounts and learns from your team's decisions. It acts through Spam Control.</p>

<div class="rounded-2xl p-6 mb-5 text-white" style="background: linear-gradient(135deg,#6366f1,#a855f7);">
    <h2 class="text-lg font-bold mb-1">Let AI catch the spam for you</h2>
    <p class="text-sm text-white/90 max-w-xl">It checks what members share, explains every decision and learns from your team.</p>
    <div class="flex flex-wrap gap-2 mt-3 text-xs font-semibold">
        <span class="bg-white/15 rounded-full px-3 py-1">Posts & Blogs</span>
        <span class="bg-white/15 rounded-full px-3 py-1">Comments</span>
        <span class="bg-white/15 rounded-full px-3 py-1">Profiles</span>
    </div>
</div>

<div class="{{ $card }} p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-4">Get Started</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 text-sm">
        <p class="flex gap-2"><span class="text-green-500">✓</span> <span><strong>Connect an AI provider.</strong> Add your API key in Settings, then use Test Connection.</span></p>
        <p class="flex gap-2"><span class="{{ $settings['active_provider'] ? 'text-green-500' : 'text-gray-300' }}">✓</span> <span><strong>Pick a provider to use.</strong> Choose it under AI Checks in Settings.</span></p>
        <p class="flex gap-2"><span class="text-green-500">✓</span> <span><strong>Set up the cron job.</strong> New content is checked each time <code>spam-guard:process-queue</code> runs — every 5 minutes by default.</span></p>
        <p class="flex gap-2"><span class="text-green-500">✓</span> <span><strong>See your first results.</strong> Open Checks and click Check Queue Now to run it right away.</span></p>
        <p class="flex gap-2"><span class="{{ !$settings['monitor_only'] ? 'text-green-500' : 'text-gray-300' }}">✓</span> <span><strong>Turn off Monitor Only.</strong> Do this once you trust the results, so it can start acting.</span></p>
    </div>
</div>

<div class="{{ $card }} p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-4">How a Check Works</h2>
    <ol class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm list-decimal list-inside">
        <li><strong>New content joins the queue.</strong> Posts, comments and profile edits you chose in Settings.</li>
        <li><strong>Known spam is caught first.</strong> Text or a website your team already marked as spam is caught without using AI.</li>
        <li><strong>Behaviour is scored.</strong> Account age, activity and reports make a 0–100 score. It helps the AI, but never decides alone.</li>
        <li><strong>The AI gives its verdict.</strong> Clean, Suspicious or Spam, with its reasoning, using your rules and the closest examples.</li>
        <li><strong>Your settings decide what happens.</strong> You choose how sure the AI must be, and what happens when it's sure.</li>
        <li><strong>Your team has the final say.</strong> Open Checks to review. Not Spam undoes a mistake; Mark as Spam catches what the AI missed.</li>
    </ol>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-5">
    <div class="rounded-xl border-2 border-red-200 dark:border-red-900 p-4">
        <p class="font-bold text-red-600 text-sm mb-1">Very sure it's spam ({{ $settings['spam_threshold'] }}% or higher)</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">The item is hidden{{ $settings['spam_threshold_action'] === 'mark_spammer' ? ', and the author is marked as Spammer' : '' }}.</p>
    </div>
    <div class="rounded-xl border-2 border-amber-200 dark:border-amber-900 p-4">
        <p class="font-bold text-amber-600 text-sm mb-1">It could be spam ({{ $settings['suspected_threshold'] }}% or higher)</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">Its author is marked Suspected. If the item is already public, it stays public.</p>
    </div>
    <div class="rounded-xl border-2 border-green-200 dark:border-green-900 p-4">
        <p class="font-bold text-green-600 text-sm mb-1">Everything else</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">No action. If the item was held, it becomes public.</p>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
    <div class="{{ $card }} p-5">
        <p class="font-bold text-sm text-gray-900 dark:text-white mb-1">Monitor Only {{ $settings['monitor_only'] ? '· In Use' : '' }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">Records the AI's decisions without changing anything, so you can see how well it works for your site.</p>
    </div>
    <div class="{{ $card }} p-5">
        <p class="font-bold text-sm text-gray-900 dark:text-white mb-1">Act Automatically {{ !$settings['monitor_only'] ? '· In Use' : '' }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">The AI hides spam and marks authors using your Settings.</p>
    </div>
</div>

<div class="rounded-2xl p-6 mb-5 text-white" style="background: linear-gradient(135deg,#059669,#10b981);">
    <h2 class="text-lg font-bold mb-1">Your decisions teach the AI</h2>
    <p class="text-sm text-white/90 max-w-xl">When your team marks a post or comment as spam or not spam in Checks, it becomes an example. Later checks use the closest ones.</p>
    <a href="/admin/spam-guard/training" class="inline-block mt-3 text-xs font-semibold bg-white/20 rounded-full px-3 py-1">Training →</a>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 gap-3 mb-5">
    <a href="/admin/spam-guard" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Overview</p>
        <p class="text-xs text-gray-400">What was caught and how much AI you've used.</p>
    </a>
    <a href="/admin/spam-guard/checks" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Checks</p>
        <p class="text-xs text-gray-400">See each result and its reasoning, then confirm or undo it.</p>
    </a>
    <a href="/admin/spam-guard/campaigns" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Campaigns</p>
        <p class="text-xs text-gray-400">Accounts sharing the same text, image or website.</p>
    </a>
    <a href="/admin/spam-guard/training" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Training</p>
        <p class="text-xs text-gray-400">See the examples the AI learns from.</p>
    </a>
    <a href="/admin/spam-guard/settings" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Settings</p>
        <p class="text-xs text-gray-400">Choose your AI provider, what to check and what happens.</p>
    </a>
    <a href="/admin/spam-control" class="{{ $card }} p-4 hover:border-brand-300 transition-colors">
        <p class="font-semibold text-sm text-gray-900 dark:text-white">Spam Control</p>
        <p class="text-xs text-gray-400">Review Suspected accounts and spammers, and change their status.</p>
    </a>
</div>

<div class="{{ $card }} p-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Good to Know</h2>
    <dl class="space-y-3 text-sm">
        <div class="flex gap-4"><dt class="w-40 flex-shrink-0 font-semibold text-gray-500">Who is never checked</dt><dd class="text-gray-600 dark:text-gray-300">Admins and editors are never checked.</dd></div>
        <div class="flex gap-4"><dt class="w-40 flex-shrink-0 font-semibold text-gray-500">Timing and cost</dt><dd class="text-gray-600 dark:text-gray-300">New content is checked every time the scheduled job runs. Your provider bills you for the tokens used.</dd></div>
        <div class="flex gap-4"><dt class="w-40 flex-shrink-0 font-semibold text-gray-500">What your provider receives</dt><dd class="text-gray-600 dark:text-gray-300">A check sends your provider the item's text, author account signals and similar examples, plus up to two images if Check Images is on.</dd></div>
        <div class="flex gap-4"><dt class="w-40 flex-shrink-0 font-semibold text-gray-500">Scope of this pass</dt><dd class="text-gray-600 dark:text-gray-300">Blog posts, comments and profile bio/website only. Private messages are not checked.</dd></div>
    </dl>
</div>
@endsection
