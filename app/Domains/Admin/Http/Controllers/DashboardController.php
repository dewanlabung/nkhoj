<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Models\Blog\Comment;
use App\Models\Blog\Category;
use App\Models\Core\ContactMessage;
use App\Models\Core\NewsletterSubscriber;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\MediaContent\Poll;
use App\Models\EmailCampaign;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends BaseAdminController
{
    public function index()
    {
        $this->requireAdmin();

        $chartLabels = [];
        $chartData   = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $chartLabels[] = $date->format('d M');
            $chartData[] = Post::whereDate('created_at', $date->toDateString())
                ->where('status', 'published')->sum('view_count') ?? 0;
        }

        return view('admin.index', [
            'stats' => [
                'users'            => User::count(),
                'posts'            => Post::count(),
                'published'        => Post::where('status', 'published')->count(),
                'comments'         => Comment::count(),
                'views'            => Post::sum('view_count'),
                'tags'             => Tag::count(),
                'pending_posts'    => Post::where('status', 'draft')->count(),
                'scheduled_posts'  => Post::where('status', 'scheduled')->count(),
                'contacts'         => ContactMessage::whereNull('read_at')->count(),
                'subscribers'      => NewsletterSubscriber::where('is_active', true)->count(),
                'pending_comments' => Comment::where('is_approved', false)->count(),
                'email_campaigns'  => EmailCampaign::count(),
                'sending_campaigns' => EmailCampaign::where('status', 'sending')->count(),
            ],
            'pendingPosts'   => Post::with('author')->where('status', 'draft')->latest()->limit(5)->get(),
            'recentComments' => Comment::with(['post', 'author'])->latest()->limit(6)->get(),
            'recentUsers'    => User::latest()->limit(8)->get(),
            'chartLabels'    => $chartLabels,
            'chartData'      => $chartData,
        ]);
    }

    public function searchAnalytics()
    {
        $this->requireAdmin();

        $topQueries = DB::table('search_logs')
            ->select('query', DB::raw('COUNT(*) as total'), DB::raw('AVG(results_count) as avg_results'))
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('query')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $zeroResults = DB::table('search_logs')
            ->select('query', DB::raw('COUNT(*) as total'))
            ->where('results_count', 0)
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('query')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $dailyVolume = DB::table('search_logs')
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', now()->subDays(14))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $totalSearches   = DB::table('search_logs')->where('created_at', '>=', now()->subDays(30))->count();
        $uniqueSearchers = DB::table('search_logs')->where('created_at', '>=', now()->subDays(30))->distinct('user_id')->count('user_id');

        // Click-through rate and average clicked position per query, the way Google
        // Search Console pairs them with impressions — joined back onto search_logs
        // since a click only records which search produced it, not the query text itself.
        $clicksByQuery = DB::table('search_result_clicks')
            ->join('search_logs', 'search_logs.id', '=', 'search_result_clicks.search_log_id')
            ->select('search_logs.query', DB::raw('COUNT(*) as clicks'), DB::raw('AVG(search_result_clicks.position) as avg_position'))
            ->where('search_result_clicks.created_at', '>=', now()->subDays(30))
            ->groupBy('search_logs.query')
            ->get()
            ->keyBy('query');

        $topQueries = $topQueries->map(function ($row) use ($clicksByQuery) {
            $click = $clicksByQuery->get($row->query);
            $row->clicks = $click->clicks ?? 0;
            $row->avg_position = $click ? round($click->avg_position, 1) : null;
            $row->ctr = $row->total > 0 ? round(($row->clicks / $row->total) * 100, 1) : 0.0;
            return $row;
        });

        $totalClicks = DB::table('search_result_clicks')->where('created_at', '>=', now()->subDays(30))->count();
        $overallCtr  = $totalSearches > 0 ? round(($totalClicks / $totalSearches) * 100, 1) : 0.0;

        $byCountry = DB::table('search_logs')
            ->select('country', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('country')
            ->groupBy('country')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $byDevice = DB::table('search_logs')
            ->select('device_type', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('device_type')
            ->groupBy('device_type')
            ->orderByDesc('total')
            ->get();

        $byType = DB::table('search_logs')
            ->select('search_type', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('search_type')
            ->groupBy('search_type')
            ->orderByDesc('total')
            ->get();

        return view('admin.search-analytics', compact(
            'topQueries', 'zeroResults', 'dailyVolume', 'totalSearches', 'uniqueSearchers',
            'byCountry', 'byDevice', 'byType', 'totalClicks', 'overallCtr'
        ));
    }

    public function analyticsReport(Request $request)
    {
        $this->requireAdmin();

        $days   = (int) $request->input('days', 30);
        $days   = in_array($days, [7, 14, 30, 90]) ? $days : 30;
        $labels = [];
        $views  = [];
        $users  = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date     = now()->subDays($i)->toDateString();
            $labels[] = now()->subDays($i)->format('d M');
            $views[]  = (int) DB::table('posts')
                ->whereDate('published_at', $date)
                ->where('status', 'published')
                ->sum('view_count');
            $users[] = User::whereDate('created_at', $date)->count();
        }

        return response()->json(compact('labels', 'views', 'users'));
    }

    public function analytics()
    {
        $this->requireAdmin();

        $days = 30;
        $chartLabels = [];
        $chartViews  = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date          = now()->subDays($i)->toDateString();
            $chartLabels[] = now()->subDays($i)->format('d M');
            $chartViews[]  = (int) DB::table('posts')
                ->whereDate('published_at', $date)
                ->where('status', 'published')
                ->sum('view_count');
        }
        $chartUsers = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $chartUsers[] = User::whereDate('created_at', now()->subDays($i)->toDateString())->count();
        }

        $topPosts = Post::with(['author', 'category'])
            ->where('status', 'published')
            ->orderByDesc('view_count')
            ->limit(10)->get();

        $topUsers = User::withCount(['posts', 'comments'])
            ->orderByDesc('posts_count')
            ->limit(8)->get();

        $topCategories = Category::withCount(['posts' => fn($q) => $q->where('status', 'published')])
            ->orderByDesc('posts_count')
            ->limit(10)->get();

        $topTags = Tag::withCount(['posts' => fn($q) => $q->where('status', 'published')])
            ->having('posts_count', '>', 0)
            ->orderByDesc('posts_count')
            ->limit(15)->get();

        $statusBreakdown = Post::selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total', 'status')->toArray();

        $postFormatBreakdown = Post::selectRaw('COALESCE(post_format,"article") as fmt, count(*) as total')
            ->groupBy('fmt')->pluck('total', 'fmt')->toArray();

        $totalViews    = (int) Post::sum('view_count');
        $totalPosts    = Post::where('status', 'published')->count();
        $avgViews      = $totalPosts > 0 ? round($totalViews / $totalPosts) : 0;
        $totalUsers    = User::count();
        $newUsersMonth = User::where('created_at', '>=', now()->startOfMonth())->count();

        // ── Polls (admin-only; the public side has no analytics view) ──────
        $totalPolls  = Poll::count();
        $activePolls = Poll::where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
        $closedPolls = $totalPolls - $activePolls;
        $totalPollVotes = (int) DB::table('poll_options')->sum('votes_count');
        $topPolls = Poll::withSum('options', 'votes_count')
            ->with('topic')
            ->orderByDesc('options_sum_votes_count')
            ->limit(8)->get();

        return view('admin.analytics', compact(
            'chartLabels', 'chartViews', 'chartUsers',
            'topPosts', 'topUsers', 'topCategories', 'topTags',
            'statusBreakdown', 'postFormatBreakdown',
            'totalViews', 'totalPosts', 'avgViews', 'totalUsers', 'newUsersMonth',
            'totalPolls', 'activePolls', 'closedPolls', 'totalPollVotes', 'topPolls'
        ));
    }
}
