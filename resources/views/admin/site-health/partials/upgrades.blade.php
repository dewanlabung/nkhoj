{{-- Upgrade runs on GitHub, the connection settings, the fix history and the snapshots. --}}
@php
$actionStatus = [
    'succeeded'   => 'text-green-600 dark:text-green-400',
    'dispatched'  => 'text-blue-600 dark:text-blue-400',
    'rolled_back' => 'text-orange-600 dark:text-orange-400',
    'failed'      => 'text-red-600 dark:text-red-400',
];
@endphp
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-1">Upgrade runs</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">Package updates never run on this server. GitHub Actions updates them on a new branch, runs the tests and opens a pull request. Merge it and Deploy ships it; if the site fails its health check after the deploy, the code goes back to the previous version by itself.</p>

        @if($githubReady)
            @if($upgrades['error'])<p class="text-xs text-red-600 dark:text-red-400 mb-2">{{ $upgrades['error'] }}</p>@endif
            @forelse($upgrades['runs'] as $run)
            <div class="flex items-center justify-between text-xs py-1.5 border-b border-gray-50 dark:border-gray-700">
                <a href="{{ $run['url'] }}" target="_blank" rel="noopener noreferrer" class="text-gray-700 dark:text-gray-300 hover:underline truncate">{{ $run['title'] }}</a>
                <span class="shrink-0 ml-2 {{ $run['conclusion'] === 'success' ? 'text-green-600 dark:text-green-400' : ($run['conclusion'] === 'failure' ? 'text-red-600 dark:text-red-400' : 'text-gray-400') }}">
                    {{ $run['status'] === 'completed' ? ($run['conclusion'] === 'success' ? 'Tests passed' : ($run['conclusion'] === 'failure' ? 'Tests failed, nothing changed' : ucfirst((string) $run['conclusion']))) : 'Running' }}
                </span>
            </div>
            @empty
            <p class="text-sm text-gray-400">No upgrade runs yet.</p>
            @endforelse

            @if(count($upgrades['pulls']))
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mt-4 mb-1">Pull requests to review</p>
            @foreach($upgrades['pulls'] as $pull)
            <div class="flex items-center justify-between text-xs py-1">
                <a href="{{ $pull['url'] }}" target="_blank" rel="noopener noreferrer" class="text-brand-600 dark:text-brand-400 hover:underline truncate">#{{ $pull['number'] }} {{ $pull['title'] }}</a>
                <span class="shrink-0 ml-2 text-gray-400">{{ $pull['state'] }}</span>
            </div>
            @endforeach
            @endif
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">Connect GitHub to turn on the Fix buttons for packages.</p>
        @endif

        <details class="mt-4" @if(!$githubReady) open @endif>
            <summary class="text-xs font-semibold text-gray-600 dark:text-gray-300 cursor-pointer">GitHub connection and weekly auto-patch</summary>
            <form method="POST" action="/admin/site-health/github" class="space-y-3 mt-3 text-sm">
                @csrf
                <label class="block">
                    <span class="text-xs text-gray-500 dark:text-gray-400">Repository (owner/name)</span>
                    <input name="github_repo" value="{{ old('github_repo', $githubSettings['repo']) }}" required class="mt-1 w-full rounded-lg border-gray-200 dark:border-gray-600 dark:bg-gray-900 text-sm">
                </label>
                <label class="block">
                    <span class="text-xs text-gray-500 dark:text-gray-400">Branch the site deploys from</span>
                    <input name="github_branch" value="{{ old('github_branch', $githubSettings['branch']) }}" required class="mt-1 w-full rounded-lg border-gray-200 dark:border-gray-600 dark:bg-gray-900 text-sm">
                </label>
                <label class="block">
                    <span class="text-xs text-gray-500 dark:text-gray-400">Fine-grained token: this repository only, permission "Actions: Read and write" {{ $githubSettings['has_token'] ? '(saved; leave empty to keep it)' : '' }}</span>
                    <input type="password" name="github_token" autocomplete="off" class="mt-1 w-full rounded-lg border-gray-200 dark:border-gray-600 dark:bg-gray-900 text-sm">
                </label>
                @if($githubSettings['has_token'])
                <label class="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><input type="checkbox" name="remove_token" value="1"> Remove the saved token</label>
                @endif
                <label class="flex items-start gap-2 text-xs text-gray-600 dark:text-gray-300">
                    <input type="checkbox" name="auto_patch" value="1" @checked($githubSettings['auto_patch']) class="mt-0.5">
                    <span>Weekly auto-patch: once a week the cronjob asks GitHub to test the safe updates and open a pull request. It never merges or deploys by itself.
                        @if($githubSettings['auto_patch_last'])<span class="block text-gray-400">Last run {{ \Carbon\Carbon::parse($githubSettings['auto_patch_last'])->diffForHumans() }}.</span>@endif
                    </span>
                </label>
                <p class="text-xs text-gray-400">On GitHub, Settings → Actions → General must allow "Read and write permissions" and "Allow GitHub Actions to create and approve pull requests", or the run cannot open its pull request.</p>
                <button type="submit" class="text-sm px-3 py-2 rounded-lg bg-brand-600 text-white hover:bg-brand-700">Save</button>
            </form>
        </details>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-4">Fix history</h2>
        @if($actions->isEmpty())
            <p class="text-sm text-gray-400">No fixes have run yet.</p>
        @else
        <div class="space-y-2">
            @foreach($actions as $action)
            <details class="text-xs">
                <summary class="cursor-pointer flex items-center justify-between gap-2">
                    <span class="text-gray-700 dark:text-gray-300">{{ \App\Services\SiteHealth\FixPlanner::LIVE_FIXES[$action->action] ?? ucfirst(str_replace('_', ' ', $action->action)) }}@if($action->target) <span class="font-mono text-gray-400">{{ Str::limit($action->target, 50) }}</span>@endif</span>
                    <span class="shrink-0 {{ $actionStatus[$action->status] ?? 'text-gray-400' }}">{{ str_replace('_', ' ', $action->status) }} · {{ $action->created_at->diffForHumans() }}</span>
                </summary>
                <div class="mt-1 pl-2 text-gray-500 dark:text-gray-400 space-y-0.5">
                    <p class="whitespace-pre-line">{{ $action->detail['message'] ?? '' }}</p>
                    @foreach($action->detail['checks'] ?? [] as $check)
                        <p>{{ $check['ok'] ? '✓' : '✗' }} {{ $check['name'] }}: {{ $check['detail'] }}</p>
                    @endforeach
                    @if($action->snapshot)<p>Snapshot {{ $action->snapshot }}, database backup: {{ $action->detail['database_backup'] ?? 'n/a' }}</p>@endif
                </div>
            </details>
            @if($action->status === 'failed' && !empty($action->detail['message']))
            <p class="text-xs text-red-600 dark:text-red-400 -mt-1">{{ $action->detail['message'] }}</p>
            @endif
            @endforeach
        </div>
        @endif

        @if($snapshots->isNotEmpty())
        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mt-5 mb-1">Snapshots (last {{ \App\Services\SiteHealth\SafetyNet::KEEP }}, in storage/app/site-health/snapshots)</p>
        @foreach($snapshots as $snap)
        <p class="text-xs text-gray-500 dark:text-gray-400"><span class="font-mono">{{ $snap['name'] }}</span> · commit {{ $snap['head'] ? substr($snap['head'], 0, 7) : 'unknown' }} · database {{ $snap['database'] }}</p>
        @endforeach
        @endif
    </div>
</div>
