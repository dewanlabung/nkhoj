<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\NotificationController;
use App\Domains\Admin\Http\Controllers\DashboardController as AdminDashboard;
use App\Domains\Admin\Http\Controllers\UserController as AdminUser;
use App\Domains\Admin\Http\Controllers\ContentController as AdminContent;
use App\Domains\Admin\Http\Controllers\SettingsController as AdminSettings;
use App\Domains\Admin\Http\Controllers\SearchIndexController as AdminSearchIndex;
use App\Domains\Admin\Http\Controllers\CronjobController as AdminCronjob;
use App\Domains\Admin\Http\Controllers\ReactionAdminController;
use App\Domains\Admin\Http\Controllers\CustomFieldAdminController;
use App\Domains\Admin\Http\Controllers\MembershipAdminController as AdminMembership;
use App\Domains\Admin\Http\Controllers\SupportController as AdminSupport;
use App\Domains\Admin\Http\Controllers\LogsController as AdminLogs;
use App\Http\Controllers\Admin\GmailOAuthController;
use App\Domains\Admin\Http\Controllers\AiController as AdminAi;
use App\Domains\Admin\Http\Controllers\SocialPageAdminController as AdminSocialPage;
use App\Domains\Admin\Http\Controllers\TopicAdminController as AdminTopic;
use App\Domains\Admin\Http\Controllers\SpamControlController as AdminSpamControl;
use App\Domains\Admin\Http\Controllers\SpamGuardAdminController as AdminSpamGuard;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\MembershipController;
use App\Domains\Membership\Http\Controllers\WebhookController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\SocialPageController;
use App\Http\Controllers\Auth\OtpController;

// Public routes
Route::get('/', [HomeController::class, 'index'])->middleware('guest.cache');
Route::get('/leaderboard', [HomeController::class, 'leaderboard']);
Route::get('/health', fn() => response()->json(['status' => 'ok', 'app' => 'nkhoj', 'time' => now()->toIso8601String()]));
Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:30,1');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:60,1');
Route::post('/search/click', [SearchController::class, 'trackClick'])->middleware('throttle:60,1');
Route::get('/blog', [BlogController::class, 'index'])->middleware('guest.cache');
Route::get('/category/{slug}', [CategoryController::class, 'show']);
Route::get('/tag/{slug}', [TagController::class, 'show'])->middleware('guest.cache');

// Topics
Route::get('/topics', [TopicController::class, 'index'])->middleware('guest.cache');
Route::get('/topics/{slug}', [TopicController::class, 'show'])->middleware('guest.cache');
Route::middleware('auth')->group(function () {
    Route::get('/my-topics', [TopicController::class, 'myTopics']);
    Route::post('/topics/{id}/follow', [TopicController::class, 'follow'])->whereNumber('id');
    Route::post('/topics/{id}/mute', [TopicController::class, 'mute'])->whereNumber('id');
});
// Post composer (create, store, edit, update, destroy). The only post writing URLs; /dashboard has none.
// Must stay registered before the /posts/{slug} show route below so "create" isn't read as a slug.
Route::middleware('auth')->group(function () {
    Route::get('/posts/create', [DashboardController::class, 'create']);
    Route::get('/posts/mine', [DashboardController::class, 'index']);
    Route::post('/thumbnails/ai-background', [\App\Domains\Blog\Http\Controllers\ThumbnailAiController::class, 'store'])->middleware('throttle:6,1,thumb-ai', 'readonly.forbid');
    Route::post('/posts', [DashboardController::class, 'store'])->middleware('readonly.forbid', 'throttle:settings-posts');
    Route::get('/posts/{id}/edit', [DashboardController::class, 'edit'])->whereNumber('id');
    Route::put('/posts/{id}', [DashboardController::class, 'update'])->whereNumber('id');
    Route::delete('/posts/{id}', [DashboardController::class, 'destroy'])->whereNumber('id')->middleware('readonly.forbid');
});

Route::get('/posts/{slug}', [PostController::class, 'show'])->middleware('guest.cache');
Route::post('/posts/{slug}/share', [PostController::class, 'share']);

// SEO
Route::get('/sitemap.xml', [SitemapController::class, 'index']);
Route::get('/feed.xml',    [SitemapController::class, 'feed']);

// Contact form (public)
Route::get('/contact',  [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');

// Newsletter subscribe (public)
Route::get('/newsletter/subscribe',             fn() => view('newsletter.subscribe'))->name('newsletter.subscribe');
Route::post('/newsletter/subscribe',            [ContactController::class, 'subscribe']);
Route::get('/newsletter/unsubscribe/{token}',   [ContactController::class, 'unsubscribe']);
// Signed links from members' newsletters.
Route::get('/newsletter/leave/{user}',  [\App\Http\Controllers\NewsletterPreferenceController::class, 'show'])->middleware(['signed', 'throttle:30,1,newsletter-leave'])->name('newsletter.leave');
Route::post('/newsletter/leave/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'leave'])->middleware(['signed', 'throttle:30,1,newsletter-leave']);
Route::post('/account/newsletter',      [\App\Http\Controllers\NewsletterPreferenceController::class, 'update'])->middleware('auth');

// Polls (public JSON endpoints)
Route::post('/polls/{pollId}/vote',    [PollController::class, 'vote'])->middleware('throttle:10,1');
Route::get('/polls/{pollId}/results',  [PollController::class, 'results']);
Route::get('/polls',                   [PollController::class, 'index']);
Route::get('/polls/{pollId}',          [PollController::class, 'show'])->whereNumber('pollId');
Route::middleware('auth')->group(function () {
    Route::get('/polls/{pollId}/edit',      [PollController::class, 'edit'])->whereNumber('pollId');
    Route::put('/polls/{pollId}',           [PollController::class, 'update'])->whereNumber('pollId');
    Route::patch('/polls/{pollId}/privacy', [PollController::class, 'privacy'])->whereNumber('pollId');
    Route::delete('/polls/{pollId}',        [PollController::class, 'destroy'])->whereNumber('pollId');
});

// Comments (auth or guest)
Route::post('/posts/{slug}/comments', [CommentController::class, 'store'])->middleware('throttle:settings-comments', 'readonly.forbid');
Route::delete('/comments/{id}', [CommentController::class, 'destroy'])->middleware('auth');
Route::post('/comments/{comment}/react', [\App\Http\Controllers\CommentReactionController::class, 'toggle']);

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:settings-login');
    Route::get('/register', [AuthController::class, 'showRegister']);
    Route::post('/register', [AuthController::class, 'register']);

    // Account recovery (public — no auth)
    Route::get('/forgot-username',          [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showForgotUsername']);
    Route::post('/forgot-username',         [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'sendUsername'])->middleware('throttle:5,10');
    Route::get('/forgot-password',          [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showForgotPassword']);
    Route::post('/forgot-password',         [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'findAccount'])->middleware('throttle:10,5');
    Route::get('/forgot-password/choose',   [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showChooseMethod']);
    Route::post('/forgot-password/choose',  [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'chooseMethod'])->middleware('throttle:5,10');
    Route::get('/forgot-password/verify',   [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showVerify']);
    Route::post('/forgot-password/verify',  [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'verify'])->middleware('throttle:10,10');
    Route::post('/forgot-password/resend',  [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'resendOtp'])->middleware('throttle:3,10');
    Route::get('/reset-password',           [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showResetPassword']);
    Route::post('/reset-password',          [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'resetPassword'])->middleware('throttle:10,10');

    // OTP Email Verification
    Route::post('/otp/send', [OtpController::class, 'sendOtp'])->middleware('throttle:5,10');
    Route::post('/otp/verify', [OtpController::class, 'verifyOtp'])->middleware('throttle:10,10');
    Route::post('/otp/resend', [OtpController::class, 'resendOtp'])->middleware('throttle:5,10');

    // Post-registration email verification (guest or unverified)
    Route::get('/verify-email',         [\App\Http\Controllers\Auth\EmailVerificationController::class, 'show']);
    Route::post('/verify-email/otp',    [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verifyOtp'])->middleware('throttle:10,10');
    Route::post('/verify-email/resend', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'resend'])->middleware('throttle:3,10');
});
// Signed email verification link (no guest/auth restriction — link arrives in email)
Route::get('/verify-email/{id}/{hash}', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verifyLink'])
    ->middleware('signed')
    ->name('verify-email.link');

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');

// Session management
Route::middleware('auth')->group(function () {
    Route::post('/api/session/refresh', function () {
        request()->session()->regenerateToken();
        return response()->json(['status' => 'ok', 'message' => 'Session refreshed']);
    })->name('session.refresh');
});

// Social OAuth routes
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');

// Profile
// Plain /profile goes to the signed-in member's own profile.
Route::get('/profile', fn () => ($username = auth()->user()->username)
    ? redirect('/profile/' . rawurlencode($username))
    : redirect('/account/personal-info'))->middleware('auth');
Route::get('/profile/{username}', [\App\Http\Controllers\ProfileController::class, 'show']);
Route::post('/follow/{id}', [\App\Http\Controllers\ProfileController::class, 'follow'])->middleware('auth');
Route::get('/account/follow-requests', [\App\Http\Controllers\ProfileController::class, 'followRequests'])->middleware('auth');
Route::post('/account/follow-requests/{id}/approve', [\App\Http\Controllers\ProfileController::class, 'approveFollowRequest'])->middleware('auth');
Route::post('/account/follow-requests/{id}/decline', [\App\Http\Controllers\ProfileController::class, 'declineFollowRequest'])->middleware('auth');
Route::post('/users/{id}/block', [\App\Http\Controllers\ProfileController::class, 'block'])->middleware('auth', 'throttle:30,1');
Route::post('/users/{id}/unblock', [\App\Http\Controllers\ProfileController::class, 'unblock'])->middleware('auth', 'throttle:30,1');
Route::get('/account/blocked-users', [\App\Http\Controllers\ProfileController::class, 'blockedUsers'])->middleware('auth');

// Reactions (works guest + auth)
Route::post('/react/{postId}', [\App\Http\Controllers\ReactionController::class, 'store'])->middleware('throttle:30,1');

// Audience/privacy — one shared endpoint for "who can see this" across content types (post, user's own email)
Route::patch('/privacy/{type}/{id}', [\App\Core\Http\Controllers\AudienceController::class, 'update'])
    ->middleware('auth', 'throttle:30,1')
    ->whereIn('type', ['post', 'user', 'user-last-seen'])
    ->whereNumber('id');

// Bookmarks + following feed (auth only)
// User media library (TinyMCE image browser + upload)
Route::middleware('auth')->prefix('user/media')->group(function () {
    Route::get('/',       [\App\Http\Controllers\UserMediaController::class, 'index']);
    Route::post('/upload', [\App\Http\Controllers\UserMediaController::class, 'upload']);
});

Route::middleware('auth')->group(function () {
    Route::get('/bookmarks', [BookmarkController::class, 'index']);
    Route::post('/bookmarks/toggle', [BookmarkController::class, 'toggle']);
    Route::delete('/bookmarks/{bookmark}', [BookmarkController::class, 'destroy']);
    Route::post('/bookmark/{postId}', [BookmarkController::class, 'togglePost']); // legacy
    Route::post('/bookmark-collections', [BookmarkController::class, 'createCollection']);
    Route::get('/following/feed', [\App\Http\Controllers\HomeController::class, 'followingFeed']);
});

// Notifications (auth only)
Route::middleware('auth')->prefix('notifications')->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::get('/recent', [NotificationController::class, 'recent']);
    Route::post('/{id}/read', [NotificationController::class, 'markRead']);
    Route::get('/count', [NotificationController::class, 'unreadCount']);
});

// Old account routes — redirect to new account portal
Route::middleware('auth')->group(function () {
    Route::get('/account/settings', fn() => redirect('/account/personal-info'));
    Route::get('/account/password', fn() => redirect('/account/security'));
    Route::get('/two-factor/setup',    [\App\Http\Controllers\TwoFactorController::class, 'setup']);
    Route::post('/two-factor/confirm', [\App\Http\Controllers\TwoFactorController::class, 'confirm']);
    Route::post('/two-factor/disable', [\App\Http\Controllers\TwoFactorController::class, 'disable']);
    Route::post('/two-factor/recovery-codes/regenerate', [\App\Http\Controllers\TwoFactorController::class, 'regenerateRecoveryCodes']);
});

// 2FA challenge (guest only — user is temporarily logged out)
Route::get('/two-factor-challenge',  [\App\Http\Controllers\TwoFactorController::class, 'challenge'])->middleware('guest');
Route::post('/two-factor-challenge', [\App\Http\Controllers\TwoFactorController::class, 'verify'])->middleware('guest');

Route::post('/announcements/{announcement}/dismiss', [\App\Domains\Announcement\Http\Controllers\AnnouncementController::class, 'dismiss'])
    ->middleware('throttle:60,1,announcement');

// Admin panel
Route::middleware('auth')->prefix('admin')->group(function () {
    // Government information sources
    Route::controller(\App\Domains\GovInfo\Http\Controllers\SourceAdminController::class)->prefix('gov-sources')->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create');
        Route::post('/', 'store');
        Route::get('/{id}/edit', 'edit')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::post('/{id}/toggle', 'toggle')->whereNumber('id');
        Route::get('/articles', 'articles');
        Route::post('/articles/{id}/draft', 'draft')->whereNumber('id')->middleware('throttle:10,1,gov-draft');
        Route::post('/{id}/test', 'test')->whereNumber('id')->middleware('throttle:20,1,gov-test');
        Route::post('/{id}/collect', 'collect')->whereNumber('id')->middleware('throttle:20,1,gov-collect');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
    });

    Route::controller(\App\Domains\Announcement\Http\Controllers\Admin\AnnouncementAdminController::class)->prefix('announcements')->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create');
        Route::get('/settings', 'settings');
        Route::put('/settings', 'saveSettings');
        Route::post('/', 'store');
        Route::get('/{announcement}/edit', 'edit');
        Route::put('/{announcement}', 'update');
        Route::delete('/{announcement}', 'destroy');
    });
    // Dashboard
    Route::get('/', [AdminDashboard::class, 'index']);
    Route::get('/analytics', [AdminDashboard::class, 'analytics']);
    Route::get('/analytics/report', [AdminDashboard::class, 'analyticsReport']);
    Route::get('/search-analytics', [AdminDashboard::class, 'searchAnalytics']);
    Route::get('/search-index',          [AdminSearchIndex::class, 'show']);
    Route::post('/search-index/rebuild', [AdminSearchIndex::class, 'rebuild']);

    // Cronjob
    Route::get('/tools/cronjob',             [AdminCronjob::class, 'index']);
    Route::post('/tools/cronjob',            [AdminCronjob::class, 'save']);
    Route::post('/tools/cronjob/reset-key',  [AdminCronjob::class, 'resetKey']);
    Route::post('/tools/cronjob/test',       [AdminCronjob::class, 'testNow']);

    // Users
    Route::get('/users',                          [AdminUser::class, 'users']);
    Route::get('/users/create',                   [AdminUser::class, 'createUser']);
    Route::post('/users',                         [AdminUser::class, 'storeUser']);
    Route::get('/users/stop-impersonating',       [AdminUser::class, 'stopImpersonating']);
    Route::get('/users/{id}',                     [AdminUser::class, 'showUser']);
    Route::get('/users/{id}/edit',                [AdminUser::class, 'editUser']);
    Route::put('/users/{id}',                     [AdminUser::class, 'updateUser']);
    Route::delete('/users/{id}',                  [AdminUser::class, 'deleteUser']);
    Route::post('/users/{id}/role',               [AdminUser::class, 'updateUserRole']);
    Route::post('/users/{id}/ban',                [AdminUser::class, 'banUser']);
    Route::get('/users/export/csv',              [AdminUser::class, 'exportCsv']);
    Route::post('/users/{id}/verify-email',       [AdminUser::class, 'verifyEmail']);
    Route::post('/users/{id}/reward-system',      [AdminUser::class, 'toggleRewardSystem']);
    Route::post('/users/{id}/impersonate',        [AdminUser::class, 'impersonate']);
    Route::get('/users/{id}/permissions',         [AdminUser::class, 'userPermissions']);
    Route::put('/users/{id}/permissions',         [AdminUser::class, 'updateUserPermissions']);

    // Topics (upgraded from the old flat Categories admin)
    Route::get('/topics',                    [AdminTopic::class, 'index']);
    Route::get('/topics/create',             [AdminTopic::class, 'create']);
    Route::post('/topics',                   [AdminTopic::class, 'store']);
    Route::post('/topics/reorder',           [AdminTopic::class, 'reorder']);
    Route::get('/topics/no-topic',           [AdminTopic::class, 'noTopic']);
    Route::post('/topics/no-topic/move',     [AdminTopic::class, 'moveNoTopic']);
    Route::get('/topics/rules',              [AdminTopic::class, 'rules']);
    Route::post('/topics/rules',             [AdminTopic::class, 'storeRules']);
    Route::post('/topics/rules/bulk',        [AdminTopic::class, 'bulkRules']);
    Route::delete('/topics/rules/{id}',      [AdminTopic::class, 'destroyRule']);
    Route::get('/topics/activity',           [AdminTopic::class, 'activity']);
    Route::get('/topics/settings',           [AdminTopic::class, 'settings']);
    Route::put('/topics/settings',           [AdminTopic::class, 'saveSettings']);
    Route::get('/topics/how-it-works',       [AdminTopic::class, 'howItWorks']);
    Route::get('/topics/{id}/edit',          [AdminTopic::class, 'edit'])->whereNumber('id');
    Route::put('/topics/{id}',               [AdminTopic::class, 'update'])->whereNumber('id');
    Route::delete('/topics/{id}',            [AdminTopic::class, 'destroy'])->whereNumber('id');

    // Spam Control: account-level moderation status, used by AI Spam Guard and by staff directly
    Route::get('/spam-control',                      [AdminSpamControl::class, 'index']);
    Route::post('/spam-control/{id}/suspected',      [AdminSpamControl::class, 'markSuspected'])->whereNumber('id');
    Route::post('/spam-control/{id}/spammer',        [AdminSpamControl::class, 'markSpammer'])->whereNumber('id');
    Route::post('/spam-control/{id}/regular',        [AdminSpamControl::class, 'markRegular'])->whereNumber('id');
    Route::post('/spam-control/{id}/read-only',      [AdminSpamControl::class, 'toggleReadOnly'])->whereNumber('id');

    // AI Spam Guard
    Route::get('/spam-guard',                        [AdminSpamGuard::class, 'overview']);
    Route::post('/spam-guard/check-now',             [AdminSpamGuard::class, 'checkNow']);
    Route::post('/spam-guard/scan-existing',         [AdminSpamGuard::class, 'scanExisting']);
    Route::get('/spam-guard/checks',                 [AdminSpamGuard::class, 'checks']);
    Route::post('/spam-guard/checks/{id}/not-spam',  [AdminSpamGuard::class, 'notSpam'])->whereNumber('id');
    Route::post('/spam-guard/checks/{id}/mark-spam', [AdminSpamGuard::class, 'markSpam'])->whereNumber('id');
    Route::get('/spam-guard/campaigns',               [AdminSpamGuard::class, 'campaigns']);
    Route::post('/spam-guard/campaigns/mark-spammers', [AdminSpamGuard::class, 'markCampaignSpammers']);
    Route::get('/spam-guard/training',                [AdminSpamGuard::class, 'training']);
    Route::delete('/spam-guard/training/{id}',        [AdminSpamGuard::class, 'removeTrainingExample'])->whereNumber('id');
    Route::get('/spam-guard/settings',                [AdminSpamGuard::class, 'settings']);
    Route::put('/spam-guard/settings',                [AdminSpamGuard::class, 'saveSettings']);
    Route::post('/spam-guard/settings/{provider}/key', [AdminSpamGuard::class, 'saveProviderKey'])->where('provider', '[a-z]+');
    Route::post('/spam-guard/settings/{provider}/test', [AdminSpamGuard::class, 'testConnection'])->where('provider', '[a-z]+');
    Route::post('/spam-guard/settings/{provider}/refresh-models', [AdminSpamGuard::class, 'refreshModels'])->where('provider', '[a-z]+');
    Route::get('/spam-guard/how-it-works',            [AdminSpamGuard::class, 'howItWorks']);
    Route::post('/topics/{id}/toggle',       [AdminTopic::class, 'toggle'])->whereNumber('id');

    // Posts
    Route::get('/posts',                     [AdminContent::class, 'posts']);
    Route::post('/posts/{id}/status',        [AdminContent::class, 'updatePostStatus']);
    Route::post('/posts/{id}/toggle-pro',    [AdminContent::class, 'togglePostPro']);
    Route::delete('/posts/{id}',             [AdminContent::class, 'deletePost']);
    Route::post('/posts/bulk',               [AdminContent::class, 'bulkPostAction']);

    // Events
    Route::get('/events',                       [AdminContent::class, 'events']);
    Route::post('/events/bulk',                 [AdminContent::class, 'bulkEventAction']);
    Route::post('/events/{id}/toggle-published',[AdminContent::class, 'toggleEventPublished']);
    Route::post('/events/{id}/toggle-featured', [AdminContent::class, 'toggleEventFeatured']);
    Route::delete('/events/{id}',               [AdminContent::class, 'deleteEvent']);

    // Recipes
    Route::get('/recipes',                       [AdminContent::class, 'recipes']);
    Route::post('/recipes/bulk',                 [AdminContent::class, 'bulkRecipeAction']);
    Route::post('/recipes/{id}/toggle-published',[AdminContent::class, 'toggleRecipePublished']);
    Route::post('/recipes/{id}/toggle-featured', [AdminContent::class, 'toggleRecipeFeatured']);
    Route::delete('/recipes/{id}',               [AdminContent::class, 'deleteRecipe']);

    // Samaj
    Route::get('/samaj',                       [AdminContent::class, 'samaj']);
    Route::get('/samaj/settings',              [AdminContent::class, 'samajSettings']);
    Route::put('/samaj/settings',              [AdminContent::class, 'updateSamajSettings']);
    Route::post('/samaj/bulk',                 [AdminContent::class, 'bulkSamajAction']);
    Route::post('/samaj/{id}/toggle-featured', [AdminContent::class, 'toggleSamajFeatured']);
    Route::delete('/samaj/{id}',               [AdminContent::class, 'deleteSamaj']);

    // Comments
    Route::get('/comments',                  [AdminContent::class, 'comments']);
    Route::post('/comments/{id}/approve',    [AdminContent::class, 'approveComment']);
    Route::delete('/comments/{id}',          [AdminContent::class, 'deleteComment']);

    // Content Reports
    Route::get('/reports',         [\App\Http\Controllers\ContentReportController::class, 'adminIndex']);
    Route::patch('/reports/{id}',  [\App\Http\Controllers\ContentReportController::class, 'adminAction']);

    // Tags
    Route::get('/tags',                      [AdminContent::class, 'tags']);
    Route::post('/tags',                     [AdminContent::class, 'storeTag']);
    Route::post('/tags/bulk-delete',         [AdminContent::class, 'bulkDeleteTags']);
    Route::patch('/tags/{id}',               [AdminContent::class, 'updateTag']);
    Route::delete('/tags/{id}',              [AdminContent::class, 'deleteTag']);

    // Recipe Categories
    Route::get('/recipe-categories',                 [AdminContent::class, 'recipeCategories']);
    Route::post('/recipe-categories',                [AdminContent::class, 'storeRecipeCategory']);
    Route::patch('/recipe-categories/{id}',          [AdminContent::class, 'updateRecipeCategory']);
    Route::post('/recipe-categories/{id}/toggle',    [AdminContent::class, 'toggleRecipeCategory']);
    Route::delete('/recipe-categories/{id}',         [AdminContent::class, 'deleteRecipeCategory']);

    // Reactions (Customization)
    Route::get('/reactions',                 [ReactionAdminController::class, 'index']);
    Route::post('/reactions',                [ReactionAdminController::class, 'store']);
    Route::patch('/reactions/{id}',          [ReactionAdminController::class, 'update'])->whereNumber('id');
    Route::post('/reactions/{id}/toggle',    [ReactionAdminController::class, 'toggle'])->whereNumber('id');
    Route::delete('/reactions/{id}',         [ReactionAdminController::class, 'destroy'])->whereNumber('id');

    // Privacy/audience override — same shared type=>column map as the user-facing endpoint
    Route::patch('/privacy/{type}/{id}', [\App\Domains\Admin\Http\Controllers\AudienceAdminController::class, 'update'])
        ->whereIn('type', ['post', 'user', 'user-last-seen'])
        ->whereNumber('id');

    // Custom Fields (Customization)
    Route::get('/custom-fields',                 [CustomFieldAdminController::class, 'index']);
    Route::post('/custom-fields',                [CustomFieldAdminController::class, 'store']);
    Route::patch('/custom-fields/{id}',          [CustomFieldAdminController::class, 'update'])->whereNumber('id');
    Route::post('/custom-fields/{id}/toggle',    [CustomFieldAdminController::class, 'toggle'])->whereNumber('id');
    Route::delete('/custom-fields/{id}',         [CustomFieldAdminController::class, 'destroy'])->whereNumber('id');

    // Event Categories
    Route::get('/event-categories',                  [AdminContent::class, 'eventCategories']);
    Route::post('/event-categories',                 [AdminContent::class, 'storeEventCategory']);
    Route::patch('/event-categories/{id}',           [AdminContent::class, 'updateEventCategory']);
    Route::post('/event-categories/{id}/toggle',     [AdminContent::class, 'toggleEventCategory']);
    Route::delete('/event-categories/{id}',          [AdminContent::class, 'deleteEventCategory']);

    // Questions
    Route::get('/questions',                       [AdminContent::class, 'questions']);
    Route::post('/questions/bulk',                 [AdminContent::class, 'bulkQuestionAction']);
    Route::post('/questions/{id}/status',          [AdminContent::class, 'updateQuestionStatus']);
    Route::delete('/questions/{id}',               [AdminContent::class, 'deleteQuestion']);
    Route::delete('/answers/{id}',                 [AdminContent::class, 'deleteAnswer']);

    // Polls
    Route::get('/polls',                     [AdminContent::class, 'polls']);
    Route::post('/polls',                    [AdminContent::class, 'storePoll']);
    Route::post('/polls/bulk',               [AdminContent::class, 'bulkPollAction']);
    Route::post('/polls/{id}/close',         [AdminContent::class, 'closePollEarly']);
    Route::delete('/polls/{id}',             [AdminContent::class, 'deletePoll']);

    // Stories
    Route::get('/stories',                   [AdminContent::class, 'stories']);
    Route::post('/stories/bulk',             [AdminContent::class, 'bulkStoryAction']);
    Route::delete('/stories/{id}',           [AdminContent::class, 'deleteStory']);

    // Ads
    Route::get('/ads',                       [AdminContent::class, 'ads']);
    Route::post('/ads',                      [AdminContent::class, 'storeAd']);
    Route::put('/ads/{id}',                  [AdminContent::class, 'updateAd']);
    Route::delete('/ads/{id}',               [AdminContent::class, 'deleteAd']);

    // Widgets
    Route::get('/push',                      [\App\Domains\Notification\Http\Controllers\PushAdminController::class, 'index']);
    Route::post('/push',                     [\App\Domains\Notification\Http\Controllers\PushAdminController::class, 'broadcast'])->middleware('throttle:5,1');
    Route::get('/rewards',                   [\App\Domains\Admin\Http\Controllers\RewardsAdminController::class, 'index']);
    Route::post('/rewards',                  [\App\Domains\Admin\Http\Controllers\RewardsAdminController::class, 'save']);
    Route::post('/rewards/referrals/{id}/{action}', [\App\Domains\Admin\Http\Controllers\RewardsAdminController::class, 'decide'])->whereNumber('id')->whereIn('action', ['approve', 'reject', 'revoke']);
    Route::controller(\App\Domains\Visa\Http\Controllers\VisaRuleAdminController::class)->prefix('visa')->group(function () {
        Route::get('/rules',          'rules');
        Route::post('/rules',         'saveRule');
        Route::post('/rules/{id}',    'saveRule')->whereNumber('id');
        Route::delete('/rules/{id}',  'deleteRule')->whereNumber('id');
        Route::get('/updates',        'updates');
        Route::post('/updates',       'read')->middleware('throttle:6,1,visa-ai');
        Route::get('/updates/{id}',   'review')->whereNumber('id');
        Route::post('/updates/{id}',  'decide')->whereNumber('id');
    });
    Route::controller(\App\Domains\Visa\Http\Controllers\VisaAdminController::class)->prefix('visa')->group(function () {
        Route::get('/insights',      'insights');
        Route::get('/',                    'index');
        Route::post('/targets',            'saveTargets');
        Route::get('/types/create',        'editType');
        Route::post('/types',              'saveType');
        Route::get('/types/{id}',          'editType')->whereNumber('id');
        Route::post('/types/{id}',         'saveType')->whereNumber('id');
        Route::get('/tests/create',        'editQuiz');
        Route::post('/tests',              'saveQuiz');
        Route::get('/tests/{id}',          'editQuiz')->whereNumber('id');
        Route::post('/tests/{id}',         'saveQuiz')->whereNumber('id');
        Route::delete('/tests/{id}',       'deleteQuiz')->whereNumber('id');
    });
    Route::get('/widgets',                   [AdminSettings::class, 'widgets']);
    Route::post('/widgets',                  [AdminSettings::class, 'storeWidget']);
    Route::get('/widgets/{id}/edit',         [AdminSettings::class, 'editWidget']);
    Route::put('/widgets/{id}',              [AdminSettings::class, 'updateWidget']);
    Route::delete('/widgets/{id}',           [AdminSettings::class, 'deleteWidget']);

    // Media
    Route::get('/media',                     [AdminContent::class, 'media']);
    Route::post('/media/upload',             [AdminContent::class, 'uploadMedia']);
    Route::delete('/media/{filename}',       [AdminContent::class, 'deleteMedia'])->where('filename', '.*');

    // Contact messages
    Route::get('/contacts',                  [AdminContent::class, 'contacts']);
    Route::post('/contacts/{id}/read',       [AdminContent::class, 'markContactRead']);
    Route::delete('/contacts/{id}',          [AdminContent::class, 'deleteContact']);

    // Newsletter
    Route::get('/newsletter',                [AdminContent::class, 'newsletter']);
    Route::post('/newsletter/send',          [AdminContent::class, 'sendNewsletter']);
    Route::get('/newsletter/export',         [AdminContent::class, 'exportSubscribers']);
    Route::delete('/newsletter/{id}',        [AdminContent::class, 'deleteSubscriber']);
    Route::get('/newsletter/templates/create', [AdminContent::class, 'createTemplate']);
    Route::get('/newsletter/templates/{id}/edit', [AdminContent::class, 'editTemplate']);
    Route::post('/newsletter/templates',     [AdminContent::class, 'storeTemplate']);
    Route::put('/newsletter/templates/{id}', [AdminContent::class, 'updateTemplate']);
    Route::delete('/newsletter/templates/{id}', [AdminContent::class, 'deleteTemplate']);

    // Newsletter Campaigns (Enhanced)
    Route::get('/newsletter/campaigns', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'campaigns'])->name('admin.newsletter.campaigns');
    Route::post('/newsletter/speed', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'speed']);
    Route::post('/newsletter/campaigns', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'createCampaign'])->name('admin.newsletter.campaigns.create');
    Route::post('/newsletter/campaigns/{id}/send', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'sendCampaign'])->name('admin.newsletter.campaigns.send');
    Route::post('/newsletter/campaigns/{id}/send-batch', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'sendNextBatch'])->name('admin.newsletter.campaigns.send-batch');
    Route::get('/newsletter/campaigns/{id}/status', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'campaignStatus'])->name('admin.newsletter.campaigns.status');
    Route::delete('/newsletter/campaigns/{id}', [\App\Domains\Newsletter\Http\Controllers\Admin\NewsletterAdminController::class, 'deleteCampaign'])->name('admin.newsletter.campaigns.delete');

    // Content Settings
    Route::get('/content-settings',          [AdminSettings::class, 'contentSettings']);
    Route::post('/content-settings',         [AdminSettings::class, 'updateContentSettings']);

    // Settings hub overview
    Route::redirect('/settings-hub', '/admin/settings');
    // Settings — main + granular sub-routes
    Route::get('/settings',                             [AdminSettings::class, 'settings']);
    Route::post('/settings',                            [AdminSettings::class, 'updateSettings']);
    Route::post('/settings/url',                        [AdminSettings::class, 'updateSettingsUrl']);
    Route::post('/settings/name',                       [AdminSettings::class, 'updateSettingsName']);
    Route::post('/settings/tagline',                    [AdminSettings::class, 'updateSettingsTagline']);
    Route::post('/settings/contact',                    [AdminSettings::class, 'updateSettingsContact']);
    Route::post('/settings/social',                     [AdminSettings::class, 'updateSettingsSocial']);
    Route::post('/settings/analytics',                  [AdminSettings::class, 'updateSettingsAnalytics']);
    Route::post('/settings/behaviour',                  [AdminSettings::class, 'updateSettingsBehaviour']);
    Route::get('/notifications-settings',               [AdminSettings::class, 'notificationsSettings']);
    Route::post('/notifications-settings/channels',     [AdminSettings::class, 'updateNotificationsChannels']);
    Route::post('/notifications-settings/defaults',     [AdminSettings::class, 'updateNotificationsDefaults']);
    Route::get('/accounts-settings',                    [AdminSettings::class, 'accountsSettings']);
    Route::post('/accounts-settings',                   [AdminSettings::class, 'updateAccountsSettings']);
    Route::get('/chat-settings',                        [AdminSettings::class, 'chatSettings']);
    Route::post('/chat-settings',                       [AdminSettings::class, 'updateChatSettings']);
    Route::get('/appearance',                           [AdminSettings::class, 'appearance']);
    Route::post('/appearance',                          [AdminSettings::class, 'updateAppearance']);
    Route::get('/auth-settings',                        [AdminSettings::class, 'authSettings']);
    Route::post('/auth-settings',                       [AdminSettings::class, 'updateAuthSettings']);
    Route::post('/settings/favicon',                    [AdminSettings::class, 'uploadFavicon']);
    Route::post('/settings/logo-dark',                  [AdminSettings::class, 'uploadLogoDark']);
    Route::post('/settings/logo-light',                 [AdminSettings::class, 'uploadLogoLight']);
    Route::post('/settings/logo-compact-dark',          [AdminSettings::class, 'uploadLogoCompactDark']);
    Route::post('/settings/logo-compact-light',         [AdminSettings::class, 'uploadLogoCompactLight']);
    Route::get('/settings/{asset}/remove',              [AdminSettings::class, 'removeBrandAsset'])->where('asset', '[a-z\-]+');

    // SEO
    Route::get('/seo',                       [AdminSettings::class, 'seo']);
    Route::post('/seo/meta',                 [AdminSettings::class, 'updateSeoMeta']);
    Route::post('/seo/robots',               [AdminSettings::class, 'updateRobots']);
    Route::post('/seo/settings',             [AdminSettings::class, 'updateSeoSettings']);

    // Roles & Permissions
    Route::get('/roles',                     [AdminUser::class, 'roles']);
    Route::post('/roles',                    [AdminUser::class, 'storeRole']);
    Route::put('/roles/{id}',                [AdminUser::class, 'updateRole']);
    Route::delete('/roles/{id}',             [AdminUser::class, 'deleteRole']);

    // Email Settings
    Route::get('/gmail/connect',             [GmailOAuthController::class, 'redirect']);
    Route::get('/gmail/callback',            [GmailOAuthController::class, 'callback']);
    Route::post('/gmail/disconnect',         [GmailOAuthController::class, 'disconnect']);

    Route::get('/email-settings',            [AdminSettings::class, 'emailSettings']);
    Route::post('/email-settings/smtp',      [AdminSettings::class, 'updateSmtpSettings']);
    Route::post('/email-settings/test',      [AdminSettings::class, 'sendTestEmail']);

    // Mail Settings (SMTP Configuration)
    Route::redirect('/mail-settings', '/admin/email-settings');

    // Security
    Route::get('/security',                  [AdminSettings::class, 'security']);
    Route::post('/security',                 [AdminSettings::class, 'updateSecurity']);
    Route::post('/security/captcha',         [AdminSettings::class, 'updateCaptcha']);
    Route::post('/security/cron/generate',   [AdminSettings::class, 'generateCronToken']);
    Route::post('/security/cron/revoke',     [AdminSettings::class, 'revokeCronToken']);
    Route::post('/security/headers',         [\App\Domains\Admin\Http\Controllers\SecurityController::class, 'updateSecurityHeaders']);
    Route::post('/security/rate-limits',     [\App\Domains\Admin\Http\Controllers\SecurityController::class, 'updateRateLimits']);
    Route::post('/security/ip-ban',          [\App\Domains\Admin\Http\Controllers\SecurityController::class, 'addBannedIp']);
    Route::post('/security/ip-unban',        [\App\Domains\Admin\Http\Controllers\SecurityController::class, 'removeBannedIp']);
    Route::get('/security/analysis',         [\App\Domains\Admin\Http\Controllers\SecurityController::class, 'analysis']);

    // Site Health
    Route::get('/site-health',               [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'index']);
    Route::post('/site-health/run',          [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'run']);
    Route::post('/site-health/optimize-table', [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'optimizeTable']);
    Route::post('/site-health/fix',          [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'fix']);
    Route::post('/site-health/fix-all-safe', [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'fixAllSafe']);
    Route::post('/site-health/upgrade',      [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'upgrade']);
    Route::post('/site-health/github',       [\App\Domains\Admin\Http\Controllers\SiteHealthController::class, 'saveGithub']);

    // Logs
    Route::get('/logs',                      [AdminLogs::class, 'index']);
    Route::post('/logs/schedule/{id}/rerun', [AdminLogs::class, 'rerunSchedule']);
    Route::get('/logs/schedule/download',    [AdminLogs::class, 'downloadScheduleLog']);
    Route::get('/logs/email/download',       [AdminLogs::class, 'downloadEmailLog']);

    // Error Log Viewer (with search/filter)
    Route::get('/error-logs',                [\App\Domains\Admin\Http\Controllers\ErrorLogViewerController::class, 'index']);
    Route::get('/error-logs/download',       [\App\Domains\Admin\Http\Controllers\ErrorLogViewerController::class, 'download']);
    Route::post('/error-logs/clear',         [\App\Domains\Admin\Http\Controllers\ErrorLogViewerController::class, 'clear']);

    // Storage
    // AI keys, shared by every AI feature
    Route::get('/ai-settings',               [\App\Domains\Admin\Http\Controllers\AiSettingsController::class, 'index']);
    Route::post('/ai-settings/{provider}',   [\App\Domains\Admin\Http\Controllers\AiSettingsController::class, 'update'])->where('provider', '[a-z]+');

    Route::get('/storage',                   [AdminSettings::class, 'storage']);
    Route::post('/storage',                  [AdminSettings::class, 'updateStorage']);

    // Cache & Backup
    Route::get('/cache',                     [AdminSettings::class, 'cache']);
    Route::post('/cache/clear',              [AdminSettings::class, 'clearCache']);
    Route::get('/queue-settings',            [AdminSettings::class, 'queueSettings']);
    Route::post('/queue-settings',           [AdminSettings::class, 'updateQueueSettings']);
    Route::get('/backup',                    [AdminSettings::class, 'backup']);

    // Deploy
    Route::get('/deploy',                    [AdminSettings::class, 'deploy']);
    Route::post('/deploy/run',               [AdminSettings::class, 'runDeploy']);

    // Navigation
    Route::get('/navigation',                [\App\Http\Controllers\NavigationController::class, 'index']);
    Route::post('/navigation',               [\App\Http\Controllers\NavigationController::class, 'store']);
    Route::post('/navigation/settings',      [\App\Http\Controllers\NavigationController::class, 'updateSettings']);
    Route::post('/navigation/reorder',       [\App\Http\Controllers\NavigationController::class, 'reorder']);
    Route::post('/navigation/quick-add',     [\App\Http\Controllers\NavigationController::class, 'quickAdd']);
    Route::post('/navigation/mobile-nav',    [\App\Http\Controllers\NavigationController::class, 'updateMobileNav']);
    Route::post('/navigation/app-menu',      [\App\Http\Controllers\NavigationController::class, 'updateAppMenu']);
    Route::post('/navigation/profile-menu',  [\App\Http\Controllers\NavigationController::class, 'updateProfileMenu']);
    Route::post('/navigation/create-menu',   [\App\Http\Controllers\NavigationController::class, 'updateCreateMenu']);
    Route::post('/navigation/menus',                   [\App\Http\Controllers\NavigationController::class, 'storeMenu']);
    Route::put('/navigation/menus/{menuId}',           [\App\Http\Controllers\NavigationController::class, 'renameMenu']);
    Route::post('/navigation/menus/{menuId}/activate', [\App\Http\Controllers\NavigationController::class, 'activateMenu']);
    Route::delete('/navigation/menus/{menuId}',        [\App\Http\Controllers\NavigationController::class, 'destroyMenu']);
    Route::put('/navigation/{id}',           [\App\Http\Controllers\NavigationController::class, 'update']);
    Route::delete('/navigation/{id}',        [\App\Http\Controllers\NavigationController::class, 'destroy']);

    // Pages
    Route::get('/pages',                     [\App\Http\Controllers\PageController::class, 'index']);
    Route::get('/pages/create',              [\App\Http\Controllers\PageController::class, 'create']);
    Route::post('/pages',                    [\App\Http\Controllers\PageController::class, 'store']);
    Route::get('/pages/{id}/edit',           [\App\Http\Controllers\PageController::class, 'edit']);
    Route::put('/pages/{id}',                [\App\Http\Controllers\PageController::class, 'update']);
    Route::delete('/pages/{id}',             [\App\Http\Controllers\PageController::class, 'destroy']);

    // Homepage section configurator
    Route::get('/homepage',  [\App\Http\Controllers\Admin\HomepageController::class, 'index']);
    Route::post('/homepage', [\App\Http\Controllers\Admin\HomepageController::class, 'update']);

    // Blog hub section configurator
    Route::get('/blog-layout',  [\App\Http\Controllers\Admin\BlogLayoutController::class, 'index']);
    Route::post('/blog-layout', [\App\Http\Controllers\Admin\BlogLayoutController::class, 'update']);
    Route::get('/questions-layout',  [\App\Http\Controllers\Admin\QuestionsLayoutController::class, 'index']);
    Route::post('/questions-layout', [\App\Http\Controllers\Admin\QuestionsLayoutController::class, 'update']);

    // Themes
    Route::get('/themes',                    [\App\Http\Controllers\ThemeController::class, 'index']);
    Route::post('/themes/{theme}/activate',  [\App\Http\Controllers\ThemeController::class, 'activate']);

    // Hashtags
    Route::get('/hashtags',                        [\App\Http\Controllers\HashtagAdminController::class, 'index']);
    Route::post('/hashtags',                       [\App\Http\Controllers\HashtagAdminController::class, 'store']);
    Route::post('/hashtags/bulk',                  [\App\Http\Controllers\HashtagAdminController::class, 'bulk']);
    Route::patch('/hashtags/{id}',                 [\App\Http\Controllers\HashtagAdminController::class, 'update'])->whereNumber('id');
    Route::get('/hashtags/settings',               [\App\Http\Controllers\HashtagAdminController::class, 'settings']);
    Route::put('/hashtags/settings',               [\App\Http\Controllers\HashtagAdminController::class, 'saveSettings']);

    // Badges
    Route::get('/badges',                              [\App\Http\Controllers\BadgeController::class, 'index']);
    Route::get('/badges/create',                       [\App\Http\Controllers\BadgeController::class, 'create']);
    Route::post('/badges',                             [\App\Http\Controllers\BadgeController::class, 'store']);
    Route::post('/badges/starter',                     [\App\Http\Controllers\BadgeController::class, 'starter']);
    Route::post('/badges/check',                       [\App\Http\Controllers\BadgeController::class, 'checkAll']);
    Route::get('/badges/members',                      [\App\Http\Controllers\BadgeController::class, 'members']);
    Route::post('/badges/bulk',                        [\App\Http\Controllers\BadgeController::class, 'bulk']);
    Route::get('/badges/requests',                     [\App\Http\Controllers\BadgeController::class, 'requests']);
    Route::post('/badges/requests/{id}',               [\App\Http\Controllers\BadgeController::class, 'decide']);
    Route::get('/badges/requests/{id}/file/{index}',   [\App\Http\Controllers\BadgeController::class, 'proof']);
    Route::get('/badges/history',                      [\App\Http\Controllers\BadgeController::class, 'history']);
    Route::get('/badges/sales.csv',                    [\App\Http\Controllers\BadgeController::class, 'salesCsv']);
    Route::get('/badges/settings',                     [\App\Http\Controllers\BadgeController::class, 'settings']);
    Route::put('/badges/settings',                     [\App\Http\Controllers\BadgeController::class, 'saveSettings']);
    Route::get('/badges/{id}/edit',                    [\App\Http\Controllers\BadgeController::class, 'edit']);
    Route::post('/badges/{id}/toggle',                 [\App\Http\Controllers\BadgeController::class, 'toggle']);
    Route::put('/badges/{id}',                         [\App\Http\Controllers\BadgeController::class, 'update']);
    Route::delete('/badges/{id}',                      [\App\Http\Controllers\BadgeController::class, 'destroy']);

    // Google News
    Route::get('/google-news',               [\App\Http\Controllers\GoogleNewsController::class, 'index']);
    Route::post('/google-news',              [\App\Http\Controllers\GoogleNewsController::class, 'update']);

    // RSS Feeds
    // The old RSS screen is now part of Government sources.
    Route::redirect('/rss-feeds', '/admin/gov-sources');

    // Localized Settings
    Route::get('/localized-settings',        [\App\Http\Controllers\LocalizedSettingsController::class, 'index']);
    Route::post('/localized-settings/general',  [\App\Http\Controllers\LocalizedSettingsController::class, 'updateGeneral']);
    Route::post('/localized-settings/cookies',  [\App\Http\Controllers\LocalizedSettingsController::class, 'updateCookies']);

    // Languages
    Route::get('/languages',                 [\App\Http\Controllers\LanguageController::class, 'index']);
    Route::post('/languages',                [\App\Http\Controllers\LanguageController::class, 'store']);
    Route::put('/languages/{id}',            [\App\Http\Controllers\LanguageController::class, 'update']);
    Route::delete('/languages/{id}',         [\App\Http\Controllers\LanguageController::class, 'destroy']);
    Route::post('/languages/default',        [\App\Http\Controllers\LanguageController::class, 'updateDefault']);
    Route::post('/languages/import',         [\App\Http\Controllers\LanguageController::class, 'import']);

    // Memberships (admin)
    Route::get('/memberships',                                      [AdminMembership::class, 'memberships']);
    Route::post('/memberships/plans',                               [AdminMembership::class, 'storePlan']);
    Route::put('/memberships/plans/{plan}',                         [AdminMembership::class, 'updatePlan']);
    Route::post('/memberships/plans/{plan}/toggle',                 [AdminMembership::class, 'togglePlan']);
    Route::delete('/memberships/plans/{plan}',                      [AdminMembership::class, 'deletePlan']);
    Route::post('/memberships/subscriptions/{subscription}/revoke',   [AdminMembership::class, 'revokeSubscription']);
    Route::post('/memberships/subscriptions/{subscription}/activate', [AdminMembership::class, 'activateSubscription']);
    Route::post('/memberships/stripe-settings',                       [AdminMembership::class, 'updateStripeSettings']);
    Route::post('/memberships/paypal-settings',                       [AdminMembership::class, 'updatePaypalSettings']);
    Route::post('/memberships/bank-settings',                         [AdminMembership::class, 'updateBankSettings']);
    Route::post('/memberships/premium-settings',                      [AdminMembership::class, 'updatePremiumSettings']);

    // Support tickets (admin)
    Route::get('/support',                              [AdminSupport::class, 'supportTickets']);
    Route::get('/support/{ticket}',                     [AdminSupport::class, 'supportShow']);
    Route::post('/support/{ticket}/reply',              [AdminSupport::class, 'supportReply']);
    Route::post('/support/{ticket}/assign',             [AdminSupport::class, 'supportAssign']);
    Route::post('/support/{ticket}/status',             [AdminSupport::class, 'supportStatus']);
    Route::delete('/support/{ticket}',                  [AdminSupport::class, 'supportDelete']);

    // Nepali conversion of English posts
    Route::get('/nepali-conversion',                        [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'index']);
    Route::post('/nepali-conversion/trash',                 [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'trash']);
    Route::post('/nepali-conversion/trashed/{id}/restore',  [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'restoreTrashed'])->whereNumber('id');
    Route::post('/nepali-conversion/{post}',                [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'convert'])->middleware('throttle:20,1');
    Route::post('/nepali-conversion/{post}/thumbnail',      [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'thumbnail']);
    Route::post('/nepali-conversion/{post}/english',        [\App\Domains\Admin\Http\Controllers\NepaliConversionController::class, 'restoreEnglish']);

    // AI Content
    Route::get('/ai-content',                           [AdminAi::class, 'aiContent']);
    Route::post('/ai-content/topics',                   [AdminAi::class, 'storeAiTopic']);
    Route::post('/ai-content/topics/{topic}/toggle',    [AdminAi::class, 'toggleAiTopic']);
    Route::post('/ai-content/topics/{topic}/language',  [AdminAi::class, 'updateAiTopicLanguage']);
    Route::post('/ai-content/topics/switch-to-nepali',  [AdminAi::class, 'switchAllTopicsToNepali']);
    Route::delete('/ai-content/topics/{topic}',         [AdminAi::class, 'deleteAiTopic']);
    Route::post('/ai-content/topics/{topic}/run',       [AdminAi::class, 'runAiTopic']);
    Route::post('/ai-content/run-all',                  [AdminAi::class, 'runAllAiTopics']);
    Route::post('/ai-content/settings',                 [AdminAi::class, 'updateGeminiSettings']);
    Route::post('/ai-content/drafts/{post}/publish',    [AdminAi::class, 'publishAiDraft']);
    Route::delete('/ai-content/drafts/{post}',          [AdminAi::class, 'deleteAiDraft']);

    Route::post('/ai-content/recipe-topics',                        [AdminAi::class, 'storeAiRecipeTopic']);
    Route::post('/ai-content/recipe-topics/run-all',                [AdminAi::class, 'runAllAiRecipeTopics']);
    Route::post('/ai-content/recipe-topics/{topic}/toggle',         [AdminAi::class, 'toggleAiRecipeTopic']);
    Route::post('/ai-content/recipe-topics/{topic}/run',            [AdminAi::class, 'runAiRecipeTopic']);
    Route::delete('/ai-content/recipe-topics/{topic}',              [AdminAi::class, 'deleteAiRecipeTopic']);
    Route::post('/ai-content/recipe-drafts/{recipe}/publish',       [AdminAi::class, 'publishAiRecipeDraft']);
    Route::delete('/ai-content/recipe-drafts/{recipe}',             [AdminAi::class, 'deleteAiRecipeDraft']);
    Route::post('/posts/{post}/ai-complete',            [AdminAi::class, 'completePost']);
    Route::post('/posts/ai-complete-all',               [AdminAi::class, 'completeAllFlagged']);
    Route::post('/comments/{comment}/suggest-reply',    [AdminAi::class, 'suggestCommentReply']);

    Route::post('/ai-content/question-topics',                      [AdminAi::class, 'storeAiQuestionTopic']);
    Route::post('/ai-content/question-topics/run-all',              [AdminAi::class, 'runAllAiQuestionTopics']);
    Route::post('/ai-content/question-topics/{topic}/toggle',       [AdminAi::class, 'toggleAiQuestionTopic']);
    Route::post('/ai-content/question-topics/{topic}/run',          [AdminAi::class, 'runAiQuestionTopic']);
    Route::delete('/ai-content/question-topics/{topic}',            [AdminAi::class, 'deleteAiQuestionTopic']);
    Route::post('/ai-content/question-drafts/{question}/publish',   [AdminAi::class, 'publishAiQuestionDraft']);
    Route::delete('/ai-content/question-drafts/{question}',         [AdminAi::class, 'deleteAiQuestionDraft']);

    // Social Pages (admin module)
    Route::get('/social-pages',                          [AdminSocialPage::class, 'adminSocialPages']);
    Route::post('/social-pages/settings',             [AdminSocialPage::class, 'saveSettings']);
    Route::post('/social-pages/posts/{postId}/action',   [AdminSocialPage::class, 'pagePostAction'])->whereNumber('postId');
    Route::post('/social-pages/{id}/action',             [AdminSocialPage::class, 'adminSocialPageAction']);

    // Page Categories
    Route::get('/page-categories',                       [AdminSocialPage::class, 'adminPageCategories']);
    Route::post('/page-categories',                      [AdminSocialPage::class, 'adminPageCategoryStore']);
    Route::post('/page-categories/{id}/toggle',          [AdminSocialPage::class, 'adminPageCategoryToggle']);
    Route::delete('/page-categories/{id}',               [AdminSocialPage::class, 'adminPageCategoryDelete']);
});

// ── Account Portal (account.dewanlabung.com.np OR /account/*) ──────────────
// Subdomain routing (requires DNS + Nginx setup for the subdomain)
Route::domain('account.' . parse_url(config('app.url'), PHP_URL_HOST))->middleware(['auth'])->group(function () {
    Route::get('/',                  [AccountController::class, 'home']);
    Route::get('/personal-info',     [AccountController::class, 'personalInfo']);
    Route::patch('/personal-info',   [AccountController::class, 'updatePersonalInfo']);
    Route::patch('/custom-fields',   [AccountController::class, 'updateCustomFields']);
    Route::post('/avatar',           [AccountController::class, 'updateAvatar']);
    Route::get('/security',          [AccountController::class, 'security']);
    Route::patch('/security/password', [AccountController::class, 'changePassword']);
    Route::get('/subscriptions',     [AccountController::class, 'subscriptions']);
    Route::get('/privacy',           [AccountController::class, 'privacy']);
    Route::delete('/delete',         [AccountController::class, 'deleteAccount']);
});

// Path-based fallback (always works, same server)
Route::middleware(['auth'])->prefix('account')->group(function () {
    Route::get('/',                    [AccountController::class, 'home']);
    Route::get('/personal-info',       [AccountController::class, 'personalInfo']);
    Route::patch('/personal-info',     [AccountController::class, 'updatePersonalInfo']);
    Route::patch('/custom-fields',     [AccountController::class, 'updateCustomFields']);
    Route::post('/avatar',             [AccountController::class, 'updateAvatar']);
    Route::get('/security',            [AccountController::class, 'security']);
    Route::patch('/security/password', [AccountController::class, 'changePassword']);
    Route::get('/subscriptions',       [AccountController::class, 'subscriptions']);
    Route::get('/privacy',             [AccountController::class, 'privacy']);
    Route::delete('/delete',           [AccountController::class, 'deleteAccount']);

    // API Tokens
    Route::get('/tokens',              [\App\Http\Controllers\Account\TokenController::class, 'index']);
    Route::post('/tokens',             [\App\Http\Controllers\Account\TokenController::class, 'store']);
    Route::delete('/tokens/{id}',      [\App\Http\Controllers\Account\TokenController::class, 'destroy']);
    Route::get('/tokens/{id}/activity',[\App\Http\Controllers\Account\TokenController::class, 'activity']);

    // Active Sessions
    Route::get('/sessions',            [\App\Http\Controllers\Account\SessionsController::class, 'index']);
    Route::delete('/sessions/{id}',    [\App\Http\Controllers\Account\SessionsController::class, 'destroy']);
    Route::delete('/sessions',         [\App\Http\Controllers\Account\SessionsController::class, 'destroyAll']);

    // Notification Preferences
    Route::get('/notifications',       [\App\Http\Controllers\Account\NotificationPreferenceController::class, 'index']);
    Route::post('/notifications',      [\App\Http\Controllers\Account\NotificationPreferenceController::class, 'update']);

    // Data & Privacy (extended)
    Route::get('/data-privacy',        [\App\Http\Controllers\Account\DataPrivacyController::class, 'index']);
    Route::post('/data-privacy/export',[\App\Http\Controllers\Account\DataPrivacyController::class, 'requestExport']);
    Route::get('/export/download',     [\App\Http\Controllers\Account\DataPrivacyController::class, 'download']);
    Route::post('/data-privacy/delete',[\App\Http\Controllers\Account\DataPrivacyController::class, 'requestDeletion']);
    Route::post('/data-privacy/cancel-deletion', [\App\Http\Controllers\Account\DataPrivacyController::class, 'cancelDeletion']);

    // Login history — merged into sessions page
    Route::redirect('/login-history', '/account/sessions', 301);

    // Linked social accounts
    Route::get('/linked-apps',           [\App\Http\Controllers\AccountController::class, 'linkedApps']);
    Route::delete('/linked-apps/{id}',   [\App\Http\Controllers\AccountController::class, 'disconnectSocialAccount']);

    // Account recovery settings
    Route::get('/recovery',              [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'showRecoverySettings']);
    Route::post('/recovery/email',       [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'saveRecoveryEmail']);
    Route::get('/recovery/verify-email', [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'verifyRecoveryEmail']);
    Route::delete('/recovery/email',     [\App\Http\Controllers\Auth\AccountRecoveryController::class, 'removeRecoveryEmail']);
});

// Membership (frontend)
Route::get('/membership', [MembershipController::class, 'plans']);
Route::get('/membership/success', [MembershipController::class, 'success']);
Route::get('/membership/pending', [MembershipController::class, 'pending'])->middleware('auth');
Route::get('/membership/{plan}/checkout', [MembershipController::class, 'checkout'])->middleware('auth');
Route::post('/membership/{plan}/process', [MembershipController::class, 'processCheckout'])->middleware('auth');
Route::post('/membership/cancel', [MembershipController::class, 'cancel'])->middleware('auth');

// Stripe webhook (no auth/csrf)
Route::post('/webhook/stripe', [WebhookController::class, 'stripe'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

// Support Center (frontend — auth required)
Route::middleware('auth')->prefix('support')->group(function () {
    Route::get('/',              [\App\Http\Controllers\SupportController::class, 'index']);
    Route::get('/create',        [\App\Http\Controllers\SupportController::class, 'create']);
    Route::post('/',             [\App\Http\Controllers\SupportController::class, 'store']);
    Route::get('/{ticket}',      [\App\Http\Controllers\SupportController::class, 'show']);
    Route::post('/{ticket}/reply', [\App\Http\Controllers\SupportController::class, 'reply']);
    Route::post('/{ticket}/close', [\App\Http\Controllers\SupportController::class, 'close']);
});

// Visa center
Route::prefix('visa')->group(function () {
    $visa = \App\Domains\Visa\Http\Controllers\VisaController::class;
    Route::get('/',                 [$visa, 'index']);
    Route::get('/test/{slug}',      [$visa, 'quiz']);
    Route::post('/test/{slug}',     [$visa, 'answer'])->middleware('auth', 'throttle:30,1,visa');
    Route::get('/test/{slug}/result', [$visa, 'result'])->middleware('auth');
    Route::post('/test/{slug}/explain', [$visa, 'explain'])->middleware('auth', 'throttle:6,1,visa-advice');
    Route::get('/path',             [$visa, 'path']);
    Route::post('/me',              [$visa, 'save'])->middleware('auth', 'throttle:30,1,visa');
    foreach (['dates', 'goal', 'readiness', 'progress'] as $section) {
        Route::put("/{$section}",    [$visa, 'saveSection'])->defaults('section', $section)->middleware('auth', 'throttle:30,1,visa');
    }
    Route::delete('/me',            [$visa, 'destroy'])->middleware('auth', 'throttle:30,1,visa');
    Route::get('/{code}',           [$visa, 'show'])->where('code', '[A-Z]-[0-9A-Z-]+');
});

// Phone and desktop alerts
Route::middleware('auth')->prefix('push')->group(function () {
    Route::get('/key',            [\App\Domains\Notification\Http\Controllers\PushController::class, 'key']);
    Route::post('/subscribe',     [\App\Domains\Notification\Http\Controllers\PushController::class, 'subscribe'])->middleware('throttle:20,1');
    Route::post('/unsubscribe',   [\App\Domains\Notification\Http\Controllers\PushController::class, 'unsubscribe'])->middleware('throttle:20,1');
    Route::post('/test',          [\App\Domains\Notification\Http\Controllers\PushController::class, 'test'])->middleware('throttle:5,1');
    Route::post('/preferences',   [\App\Domains\Notification\Http\Controllers\PushController::class, 'preferences']);
});

// GitHub deploy webhook (no auth, verified by HMAC secret)
// Laravel 13 renamed the CSRF middleware; excluding the old name no longer excludes it.
Route::post('/webhook/deploy', [AdminSettings::class, 'webhookDeploy'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

// Public cronjob endpoint (no auth, verified by its own rotatable key) — see
// Admin > Tools > Cronjob > Setup Guide. Drives every background task from
// one URL a host's crontab, cPanel or a Docker sidecar can hit, with no
// `php artisan schedule:run` crontab entry required.
Route::get('/cronjob.php', [\App\Http\Controllers\CronjobRunController::class, 'run']);

// Post Series
Route::get('/series', [\App\Http\Controllers\PostSeriesController::class, 'index']);
Route::get('/series/create', [\App\Http\Controllers\PostSeriesController::class, 'create'])->middleware('auth');
Route::post('/series', [\App\Http\Controllers\PostSeriesController::class, 'store'])->middleware('auth');
Route::get('/series/{series:slug}', [\App\Http\Controllers\PostSeriesController::class, 'show']);

// Questions (public)
Route::get('/questions',                          [\App\Http\Controllers\QuestionController::class, 'index']);
Route::get('/ask-question',                       [\App\Http\Controllers\QuestionController::class, 'create']);
Route::post('/ask-question',                      [\App\Http\Controllers\QuestionController::class, 'store'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::get('/questions/similar',                  [\App\Http\Controllers\QuestionController::class, 'similar'])->middleware('throttle:30,1');
Route::get('/questions/{slug}',                   [\App\Http\Controllers\QuestionController::class, 'show']);
Route::post('/questions/{id}/answers',            [\App\Http\Controllers\QuestionController::class, 'storeAnswer'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/questions/{id}/best/{answer}',      [\App\Http\Controllers\QuestionController::class, 'markBestAnswer'])->middleware('auth', 'throttle:30,1');
Route::post('/questions/{id}/vote',               [\App\Http\Controllers\QuestionController::class, 'voteQuestion'])->middleware('auth', 'throttle:60,1');
Route::post('/questions/{id}/follow',             [\App\Http\Controllers\QuestionController::class, 'toggleFollow'])->middleware('auth', 'throttle:30,1');
Route::post('/questions/{id}/bookmark',           [\App\Http\Controllers\QuestionController::class, 'toggleBookmark'])->middleware('auth', 'throttle:30,1');
Route::post('/questions/{id}/flag',               [\App\Http\Controllers\QuestionController::class, 'flagQuestion'])->middleware('auth', 'throttle:15,1');
Route::post('/questions/{id}/close',              [\App\Http\Controllers\QuestionController::class, 'closeQuestion'])->middleware('auth', 'throttle:30,1');
Route::post('/questions/{id}/reopen',             [\App\Http\Controllers\QuestionController::class, 'reopenQuestion'])->middleware('auth', 'throttle:30,1');
Route::get('/questions/{id}/edit',                [\App\Http\Controllers\QuestionController::class, 'edit'])->middleware('auth');
Route::put('/questions/{id}',                     [\App\Http\Controllers\QuestionController::class, 'update'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/answers/{id}/vote',                 [\App\Http\Controllers\QuestionController::class, 'voteAnswer'])->middleware('auth', 'throttle:60,1');
Route::post('/answers/{id}/comments',             [\App\Http\Controllers\QuestionController::class, 'storeComment'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::put('/answers/{id}',                       [\App\Http\Controllers\QuestionController::class, 'updateAnswer'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');

// Social Pages (Facebook-style pages)
Route::get('/pages',                                [SocialPageController::class, 'index']);
// Page messages (before /pages/{slug}, so "messages" is not read as a page)
Route::middleware('auth')->group(function () {
    Route::get('/pages/messages',                         [\App\Http\Controllers\PageMessageController::class, 'mine']);
    Route::get('/pages/{slug}/messages',                  [\App\Http\Controllers\PageMessageController::class, 'thread']);
    Route::get('/pages/{slug}/inbox',                     [\App\Http\Controllers\PageMessageController::class, 'inbox']);
    Route::get('/pages/{slug}/inbox/{conversation}',      [\App\Http\Controllers\PageMessageController::class, 'inboxThread'])->whereNumber('conversation');
    Route::middleware(['readonly.forbid', 'throttle:20,1,page-message'])->group(function () {
        Route::post('/pages/{slug}/messages',             [\App\Http\Controllers\PageMessageController::class, 'send']);
        Route::post('/pages/{slug}/inbox/{conversation}', [\App\Http\Controllers\PageMessageController::class, 'reply'])->whereNumber('conversation');
    });
});
Route::get('/pages/map',                            [SocialPageController::class, 'mapView']);
Route::get('/api/pages/map-pins',                   [SocialPageController::class, 'mapPins']);
Route::get('/pages/start',                          [SocialPageController::class, 'intro']);
Route::middleware('auth')->group(function () {
    // Create
    Route::get('/pages/create',                              [SocialPageController::class, 'create']);
    Route::post('/pages',                                    [SocialPageController::class, 'store']);
    Route::get('/api/pages/check-username',                  [SocialPageController::class, 'checkUsername']);
    // Follow
    Route::post('/pages/{slug}/follow',                      [SocialPageController::class, 'follow'])->name('pages.follow');
    // Posts
    Route::post('/pages/{slug}/posts',                       [SocialPageController::class, 'storePost']);
    Route::delete('/pages/{slug}/posts/{postId}',            [SocialPageController::class, 'deletePost']);
    Route::post('/pages/{slug}/posts/{postId}/like',         [SocialPageController::class, 'likePost']);
    Route::post('/pages/{slug}/posts/{postId}/react',        [SocialPageController::class, 'reactPost']);
    Route::get('/pages/{slug}/posts/{postId}/comments',      [SocialPageController::class, 'loadComments']);
    Route::post('/pages/{slug}/posts/{postId}/comments',     [SocialPageController::class, 'storeComment']);
    Route::delete('/pages/{slug}/posts/{postId}/comments/{commentId}', [SocialPageController::class, 'deleteComment']);
    Route::post('/pages/{slug}/posts/{postId}/pin',          [SocialPageController::class, 'pinPost']);
    Route::delete('/pages/{slug}/posts/{postId}/pin',        [SocialPageController::class, 'unpinPost']);
    Route::post('/pages/{slug}/posts/{entityId}/report',     [SocialPageController::class, 'report'])->defaults('type', 'post');
    // Reviews
    Route::post('/pages/{slug}/reviews',                     [SocialPageController::class, 'storeReview']);
    Route::delete('/pages/{slug}/reviews',                   [SocialPageController::class, 'deleteReview']);
    Route::post('/pages/{slug}/reviews/{entityId}/report',   [SocialPageController::class, 'report'])->defaults('type', 'review');
    // Reports
    Route::post('/pages/{slug}/report',                      [SocialPageController::class, 'report']);
    // Moderation queue
    Route::get('/pages/{slug}/moderation',                   [SocialPageController::class, 'moderationQueue']);
    Route::post('/pages/{slug}/moderation/{reportId}',       [SocialPageController::class, 'moderationAction']);
    // Admin management
    Route::get('/pages/{slug}/admins',                       [SocialPageController::class, 'manageAdmins']);
    Route::post('/pages/{slug}/admins/invite',               [SocialPageController::class, 'inviteAdmin']);
    Route::post('/pages/{slug}/admins/accept',               [SocialPageController::class, 'acceptAdminInvite']);
    Route::delete('/pages/{slug}/admins/{userId}',           [SocialPageController::class, 'removeAdmin']);
    // Verification
    Route::post('/pages/{slug}/request-verification',        [SocialPageController::class, 'requestVerification']);
    // Status
    Route::post('/pages/{slug}/disable',                     [SocialPageController::class, 'disable']);
    Route::post('/pages/{slug}/enable',                      [SocialPageController::class, 'enable']);
    Route::delete('/pages/{slug}',                           [SocialPageController::class, 'destroy']);
    // Dashboard & Settings
    Route::get('/pages/{slug}/dashboard',                    [SocialPageController::class, 'dashboard']);
    Route::get('/pages/{slug}/settings',                     [SocialPageController::class, 'settings']);
    Route::put('/pages/{slug}/settings',                     [SocialPageController::class, 'updateSettings']);
    // Poll voting
    Route::post('/pages/{slug}/posts/{postId}/vote',         [SocialPageController::class, 'votePoll']);
    // Q&A
    Route::post('/pages/{slug}/qna',                         [SocialPageController::class, 'storeQna']);
    Route::post('/pages/{slug}/qna/{qnaId}/answer',          [SocialPageController::class, 'answerQna']);
    Route::delete('/pages/{slug}/qna/{qnaId}',               [SocialPageController::class, 'deleteQna']);
    // Products
    Route::post('/pages/{slug}/products',                    [SocialPageController::class, 'storeProduct']);
    Route::delete('/pages/{slug}/products/{productId}',      [SocialPageController::class, 'deleteProduct']);
    // Announcement & Highlights
    Route::post('/pages/{slug}/announcement',                [SocialPageController::class, 'updateAnnouncement']);
    Route::post('/pages/{slug}/highlights',                  [SocialPageController::class, 'updateHighlights']);
    // Archive
    Route::post('/pages/{slug}/archive',                     [SocialPageController::class, 'archive']);
    Route::post('/pages/{slug}/unarchive',                   [SocialPageController::class, 'unarchive']);
    // Blocking
    Route::get('/pages/{slug}/blocked-users',                [SocialPageController::class, 'blockedUsers']);
    Route::post('/pages/{slug}/block/{userId}',              [SocialPageController::class, 'blockUser']);
    Route::delete('/pages/{slug}/block/{userId}',            [SocialPageController::class, 'unblockUser']);
    // Activity log
    Route::get('/pages/{slug}/activity-log',                 [SocialPageController::class, 'activityLog']);
    // Stories
    Route::get('/pages/{slug}/stories',                      [SocialPageController::class, 'stories']);
    Route::post('/pages/{slug}/stories',                     [SocialPageController::class, 'storeStory']);
    Route::delete('/pages/{slug}/stories/{storyId}',         [SocialPageController::class, 'deleteStory']);
    // Notification preferences (for followers)
    Route::post('/pages/{slug}/notification-prefs',          [SocialPageController::class, 'updateNotificationPrefs']);
    // Comments manager
    Route::get('/pages/{slug}/comments-manager',             [SocialPageController::class, 'commentsManager']);
    // Follow suggestions API
    Route::get('/api/pages/{slug}/suggestions',              [SocialPageController::class, 'followSuggestions']);
    // FAQ
    Route::post('/pages/{slug}/faq',                         [SocialPageController::class, 'storeFaq']);
    Route::put('/pages/{slug}/faq/{faqId}',                  [SocialPageController::class, 'updateFaq']);
    Route::delete('/pages/{slug}/faq/{faqId}',               [SocialPageController::class, 'deleteFaq']);
    // Data export (owner only)
    Route::get('/pages/{slug}/export',                       [SocialPageController::class, 'exportData']);
});
Route::get('/pages/{slug}',                         [SocialPageController::class, 'show']);

// Dashboard (auth required)
Route::middleware('auth')->prefix('dashboard')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/analytics', [DashboardController::class, 'analytics']);
    Route::get('/pages', [SocialPageController::class, 'myPages']);
});

// Content reporting
Route::middleware('auth')->post('/report', [\App\Http\Controllers\ContentReportController::class, 'store'])->middleware('throttle:10,1');

// Recipes community
Route::get('/recipe',                  [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'index']);
Route::get('/recipe/create',           [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'create'])->middleware('auth');
Route::post('/recipe',                 [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'store'])->middleware('auth');
Route::get('/recipe/{slug}',           [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'show']);
Route::get('/recipe/{recipe}/edit',    [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'edit'])->whereNumber('recipe')->middleware('auth');
Route::put('/recipe/{recipe}',         [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'update'])->whereNumber('recipe')->middleware('auth');
Route::delete('/recipe/{recipe}',      [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'destroy'])->whereNumber('recipe')->middleware('auth');
Route::post('/recipe/{recipe}/like',   [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'like'])->whereNumber('recipe')->middleware('throttle:30,1')->middleware('auth');
Route::post('/recipe/{recipe}/rate',   [\App\Domains\Recipes\Http\Controllers\RecipeController::class, 'rate'])->whereNumber('recipe')->middleware('throttle:5,1')->middleware('auth');

// Events community
Route::get('/events',                    [\App\Http\Controllers\EventController::class, 'index']);
Route::get('/events/create',             [\App\Http\Controllers\EventController::class, 'create'])->middleware('auth');
Route::post('/events',                   [\App\Http\Controllers\EventController::class, 'store'])->middleware('auth');
Route::get('/events/{slug}',             [\App\Http\Controllers\EventController::class, 'show']);
Route::get('/events/{event}/edit',       [\App\Http\Controllers\EventController::class, 'edit'])->whereNumber('event')->middleware('auth');
Route::put('/events/{event}',            [\App\Http\Controllers\EventController::class, 'update'])->whereNumber('event')->middleware('auth');
Route::delete('/events/{event}',         [\App\Http\Controllers\EventController::class, 'destroy'])->whereNumber('event')->middleware('auth');
Route::post('/events/{event}/attend',    [\App\Http\Controllers\EventController::class, 'attend'])->middleware('auth');
Route::get('/events/{event}/attendees/export', [\App\Http\Controllers\EventController::class, 'exportAttendees'])->middleware('auth');

// Samaj (formerly "Communities" — groups with admin-moderated membership, invites, a
// Q&A/Articles feed, a timeline and proposals; see App\Domains\Samaj)
Route::get('/samaj',                        [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'index']);
Route::get('/samaj/create',                 [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'create'])->middleware('auth');
Route::post('/samaj',                        [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'store'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::get('/samaj/{slug}',                  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'show']);
Route::get('/samaj/{slug}/settings',         [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'settings'])->middleware('auth');
Route::put('/samaj/{slug}/settings',         [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'updateSettings'])->middleware('auth', 'readonly.forbid');
Route::delete('/samaj/{slug}/cover',         [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'removeCover'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/join',            [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'join'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/leave',           [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'leave'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/invite',          [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'invite'])->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/invite/accept',   [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'acceptInvite'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/invite/decline',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'declineInvite'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/members/{userId}/approve', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'approveMember'])->whereNumber('userId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/members/{userId}/reject',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'rejectMember'])->whereNumber('userId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/admins/{userId}/role',     [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'setAdminRole'])->whereNumber('userId')->middleware('auth', 'readonly.forbid');
Route::delete('/samaj/{slug}/admins/{userId}',        [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'removeAdmin'])->whereNumber('userId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/posts',           [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storePost'])->middleware('auth', 'throttle:15,1', 'readonly.forbid');
Route::post('/samaj/{slug}/posts/{postId}/approve', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'approvePost'])->whereNumber('postId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/posts/{postId}/reject',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'rejectPost'])->whereNumber('postId')->middleware('auth', 'readonly.forbid');
Route::delete('/samaj/{slug}/posts/{postId}',       [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'destroyPost'])->whereNumber('postId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj-posts/{postId}/like',      [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'toggleLike'])->whereNumber('postId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj-posts/{postId}/comments',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeComment'])->whereNumber('postId')->middleware('auth', 'throttle:15,1', 'readonly.forbid');
Route::post('/samaj/{slug}/timeline',                  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeTimelineEntry'])->middleware('auth', 'throttle:15,1', 'readonly.forbid');
Route::post('/samaj/{slug}/timeline/{entryId}/approve', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'approveTimelineEntry'])->whereNumber('entryId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/timeline/{entryId}/reject',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'rejectTimelineEntry'])->whereNumber('entryId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/proposals',                    [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeProposal'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::post('/samaj/{slug}/proposals/{proposalId}/vote',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'voteProposal'])->whereNumber('proposalId')->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/proposals/{proposalId}/close', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'closeProposal'])->whereNumber('proposalId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/aid',                      [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeAidPost'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::post('/samaj/{slug}/aid/{postId}/respond',     [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'respondToAidPost'])->whereNumber('postId')->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/aid/{postId}/resolve',     [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'resolveAidPost'])->whereNumber('postId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/resources',                    [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeResource'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::post('/samaj/{slug}/resources/{resourceId}/approve', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'approveResource'])->whereNumber('resourceId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/resources/{resourceId}/reject',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'rejectResource'])->whereNumber('resourceId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/resources/{resourceId}/vouch',   [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'vouchResource'])->whereNumber('resourceId')->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/chapters',                     [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'storeChapter'])->middleware('auth', 'throttle:10,1', 'readonly.forbid');
Route::post('/samaj/{slug}/chapters/{chapterId}/join',    [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'joinChapter'])->whereNumber('chapterId')->middleware('auth', 'throttle:20,1', 'readonly.forbid');
Route::post('/samaj/{slug}/chapters/{chapterId}/leave',   [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'leaveChapter'])->whereNumber('chapterId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/chapters/{chapterId}/delete',  [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'deleteChapter'])->whereNumber('chapterId')->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/pin',             [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'togglePin'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/notifications',   [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'setNotificationLevel'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/buddy',           [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'toggleBuddy'])->middleware('auth', 'readonly.forbid');
Route::post('/samaj/{slug}/posts/{postId}/fact-check', [\App\Domains\Samaj\Http\Controllers\SamajController::class, 'factCheckPost'])->whereNumber('postId')->middleware('auth', 'throttle:20,1');

// Old "Communities" URLs — kept as permanent redirects so existing links/bookmarks still resolve.
Route::redirect('/communities', '/samaj', 301);
Route::redirect('/communities/create', '/samaj/create', 301);
Route::get('/communities/{slug}', fn (string $slug) => redirect("/samaj/{$slug}", 301));
Route::get('/communities/{slug}/settings', fn (string $slug) => redirect("/samaj/{$slug}/settings", 301));

// ─── Live Streaming ───────────────────────────────────────────────────────────
Route::get('/live',                        [\App\Http\Controllers\LiveStreamController::class, 'index']);
Route::get('/live/create',                 [\App\Http\Controllers\LiveStreamController::class, 'create'])->middleware('auth');
Route::post('/live',                       [\App\Http\Controllers\LiveStreamController::class, 'store'])->middleware('auth');
Route::get('/live/{liveStream}',           [\App\Http\Controllers\LiveStreamController::class, 'show']);
Route::post('/live/{liveStream}/end',      [\App\Http\Controllers\LiveStreamController::class, 'end'])->middleware('auth');
Route::post('/live/{liveStream}/chat',     [\App\Http\Controllers\LiveStreamController::class, 'chat'])->middleware('throttle:30,1');
Route::get('/live/{liveStream}/poll',      [\App\Http\Controllers\LiveStreamController::class, 'poll']);

// ─── Reels ────────────────────────────────────────────────────────────────────
Route::get('/reels',                    [\App\Http\Controllers\ReelController::class, 'index']);
Route::get('/reels/create',             [\App\Http\Controllers\ReelController::class, 'create'])->middleware('auth');
Route::post('/reels',                   [\App\Http\Controllers\ReelController::class, 'store'])->middleware('auth');
Route::post('/reels/{reel}/like',       [\App\Http\Controllers\ReelController::class, 'like'])->middleware('auth');
Route::post('/reels/{reel}/comment',    [\App\Http\Controllers\ReelController::class, 'comment'])->middleware('auth');
Route::get('/reels/{reel}/comments',    [\App\Http\Controllers\ReelController::class, 'comments']);

// ─── Watch Party ──────────────────────────────────────────────────────────────
Route::get('/watch-party',                          [\App\Http\Controllers\WatchPartyController::class, 'index']);
Route::get('/watch-party/create',                   [\App\Http\Controllers\WatchPartyController::class, 'create'])->middleware('auth');
Route::post('/watch-party',                         [\App\Http\Controllers\WatchPartyController::class, 'store'])->middleware('auth');
Route::get('/watch-party/{code}',                   [\App\Http\Controllers\WatchPartyController::class, 'show']);
Route::post('/watch-party/{code}/join',             [\App\Http\Controllers\WatchPartyController::class, 'join'])->middleware('auth');
Route::middleware('auth')->group(function () {
    Route::post('/watch-party/{watchParty}/sync',    [\App\Http\Controllers\WatchPartyController::class, 'sync']);
    Route::get('/watch-party/{watchParty}/sync',     [\App\Http\Controllers\WatchPartyController::class, 'getSync']);
    Route::post('/watch-party/{watchParty}/message', [\App\Http\Controllers\WatchPartyController::class, 'sendMessage'])->middleware('throttle:30,1');
    Route::get('/watch-party/{watchParty}/messages', [\App\Http\Controllers\WatchPartyController::class, 'pollMessages']);
});

// ─── Virtual Gifts / Wallet ───────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/wallet',               [\App\Http\Controllers\GiftController::class, 'wallet']);
    Route::post('/gifts/{user}',        [\App\Http\Controllers\GiftController::class, 'send'])->middleware('throttle:20,1');
});

// ─── Inbox / Disappearing DMs ─────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/inbox',                                [\App\Http\Controllers\InboxController::class, 'index']);
    Route::get('/inbox/{conversation}',                 [\App\Http\Controllers\InboxController::class, 'show']);
    Route::post('/inbox/start',                         [\App\Http\Controllers\InboxController::class, 'start']);
    Route::post('/inbox/{conversation}/send',           [\App\Http\Controllers\InboxController::class, 'send'])->middleware('throttle:60,1');
    Route::get('/inbox/{conversation}/poll',            [\App\Http\Controllers\InboxController::class, 'poll']);
    Route::post('/inbox/{conversation}/typing',         [\App\Http\Controllers\InboxController::class, 'typing'])->middleware('throttle:30,1');
    Route::delete('/inbox/{conversation}/messages/{message}', [\App\Http\Controllers\InboxController::class, 'destroy']);
});

// ─── Stories & Highlights ─────────────────────────────────────────────────────
Route::get('/stories',                                      [\App\Http\Controllers\StoryController::class, 'index']);
// Static segments must come before {story} wildcard to avoid 404
Route::middleware('auth')->group(function () {
    Route::get('/stories/create', function () {
        $myPosts = \App\Domains\Blog\Models\Post::where('author_id', auth()->id())
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->select(['id', 'title', 'slug', 'thumbnail_url', 'published_at'])
            ->limit(30)
            ->get();
        return view('stories.create', compact('myPosts'));
    });
    Route::get('/stories/highlights',                       [\App\Http\Controllers\StoryController::class, 'highlightsIndex']);
    Route::post('/stories',                                 [\App\Http\Controllers\StoryController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/stories/{story}',                       [\App\Http\Controllers\StoryController::class, 'destroy']);
    Route::post('/highlights',                              [\App\Http\Controllers\StoryController::class, 'storeHighlight']);
    Route::post('/highlights/{highlight}/add',              [\App\Http\Controllers\StoryController::class, 'addToHighlight']);
    Route::delete('/highlights/{highlight}',                [\App\Http\Controllers\StoryController::class, 'destroyHighlight']);
});
// Wildcard after static segments so /stories/create and /stories/highlights are not swallowed
Route::get('/stories/{story}',                              [\App\Http\Controllers\StoryController::class, 'show']);
// Reactions (works guest + auth, like Post's)
Route::post('/stories/{storyId}/react',                     [\App\Domains\Blog\Http\Controllers\StoryReactionController::class, 'store'])->middleware('throttle:30,1');

// ─── Trending Topics ──────────────────────────────────────────────────────────
Route::get('/trending',                                     [\App\Http\Controllers\TrendingController::class, 'index']);

// ─── Broadcast Channels ───────────────────────────────────────────────────────
Route::get('/channels',                                     [\App\Http\Controllers\BroadcastChannelController::class, 'index']);
Route::get('/channels/create',                              [\App\Http\Controllers\BroadcastChannelController::class, 'create'])->middleware('auth');
Route::post('/channels',                                    [\App\Http\Controllers\BroadcastChannelController::class, 'store'])->middleware('auth');
Route::get('/channels/{broadcastChannel:slug}',             [\App\Http\Controllers\BroadcastChannelController::class, 'show']);
Route::middleware('auth')->group(function () {
    Route::post('/channels/{broadcastChannel:slug}/subscribe', [\App\Http\Controllers\BroadcastChannelController::class, 'subscribe']);
    Route::post('/channels/{broadcastChannel:slug}/broadcast', [\App\Http\Controllers\BroadcastChannelController::class, 'broadcast'])->middleware('throttle:20,1');
    Route::post('/channel-messages/{channelMessage}/react',    [\App\Http\Controllers\BroadcastChannelController::class, 'react']);
});

// ─── QR Profile Card ──────────────────────────────────────────────────────────
Route::get('/profile/{username}/qr-card',                   [\App\Http\Controllers\QrCardController::class, 'show']);

// Hashtags
Route::get('/hashtags',                        [\App\Http\Controllers\HashtagController::class, 'index']);
Route::get('/hashtags/{slug}/card',            [\App\Http\Controllers\HashtagController::class, 'card'])->middleware('throttle:60,1');
Route::get('/hashtags/{slug}',                 [\App\Http\Controllers\HashtagController::class, 'show']);
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::post('/hashtags/summary',               [\App\Http\Controllers\HashtagController::class, 'summary']);
    Route::post('/hashtags/welcome',               [\App\Http\Controllers\HashtagController::class, 'welcome']);
    Route::post('/hashtags/{id}/follow',           [\App\Http\Controllers\HashtagController::class, 'follow'])->whereNumber('id');
    Route::post('/hashtags/{id}/mute',             [\App\Http\Controllers\HashtagController::class, 'mute'])->whereNumber('id');
    Route::post('/hashtags/{id}/bell',             [\App\Http\Controllers\HashtagController::class, 'bell'])->whereNumber('id');
});

// Badges (members)
Route::get('/badges',                      [\App\Http\Controllers\MemberBadgeController::class, 'index']);
Route::get('/badges/{id}',                 [\App\Http\Controllers\MemberBadgeController::class, 'show'])->whereNumber('id');
Route::get('/profile/{username}/badges',   [\App\Http\Controllers\MemberBadgeController::class, 'member']);
Route::middleware('auth')->group(function () {
    Route::get('/my-badges',               [\App\Http\Controllers\MemberBadgeController::class, 'mine']);
    Route::post('/my-badges',              [\App\Http\Controllers\MemberBadgeController::class, 'saveMine']);
    Route::post('/badges/{id}/request',     [\App\Http\Controllers\MemberBadgeController::class, 'request'])->middleware('throttle:5,1')->whereNumber('id');
    Route::post('/badges/{id}/buy',         [\App\Http\Controllers\MemberBadgeController::class, 'buy'])->middleware('throttle:5,1')->whereNumber('id');
});

// ─── Static Pages (catch-all — must be last) ──────────────────────────────────
// Serves admin-created pages at /{slug} e.g. /privacy-policy, /terms
Route::get('/{slug}', [\App\Http\Controllers\PageController::class, 'showPublic'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
