<?php

use App\Domains\Account\Http\Controllers\Api\V1\AccountController as AccountApiController;
use App\Http\Controllers\Api\AIController;
use App\Http\Controllers\Api\V1;
use Illuminate\Support\Facades\Route;

// Legacy AI routes
Route::middleware('throttle:60,1')->group(function () {
    Route::post('/ai/author',       [AIController::class, 'author']);
    Route::post('/ai/moderation',   [AIController::class, 'moderation']);
    Route::post('/ai/search',       [AIController::class, 'search']);
    Route::post('/ai/survey/{id}',  [AIController::class, 'survey']);
    Route::post('/ai/newsletter',   [AIController::class, 'newsletter']);
});

// API v1
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Auth — register, issue / revoke tokens
    Route::post('/auth/register', [V1\AuthController::class, 'register'])->middleware('throttle:10,1,register');
    Route::post('/auth/token',    [V1\AuthController::class, 'token'])->middleware('throttle:10,1,sign-in', 'throttle:settings-login');
    Route::post('/auth/forgot-password', [V1\AuthController::class, 'forgotPassword'])->middleware('throttle:5,10,forgot');
    Route::delete('/auth/token',  [V1\AuthController::class, 'revoke'])->middleware('auth:sanctum');
    Route::get('/auth/me',        [V1\AuthController::class, 'me'])->middleware('auth:sanctum');

    // Public content endpoints (read-only, throttled)
    Route::middleware('throttle:120,1,read')->group(function () {
        Route::get('/blog',               [V1\BlogController::class, 'index']);
        Route::get('/posts',              [V1\PostController::class, 'index']);
        Route::get('/posts/{slug}',       [V1\PostController::class, 'show']);
        Route::get('/events',             [V1\EventController::class, 'index']);
        Route::get('/events/{slug}',      [V1\EventController::class, 'show']);
        Route::get('/recipes',            [V1\RecipeController::class, 'index']);
        Route::get('/recipes/{slug}',     [V1\RecipeController::class, 'show']);
        Route::get('/samaj',               [V1\SamajController::class, 'index']);
        Route::get('/samaj/{slug}',        [V1\SamajController::class, 'show'])->middleware('optional.auth:sanctum');
        Route::get('/samaj/{slug}/posts',  [V1\SamajController::class, 'posts'])->middleware('optional.auth:sanctum');
        Route::get('/samaj/{slug}/aid',    [V1\SamajController::class, 'aidPosts'])->middleware('optional.auth:sanctum');
        Route::get('/samaj/{slug}/resources', [V1\SamajController::class, 'resources'])->middleware('optional.auth:sanctum');
        Route::get('/samaj/{slug}/chapters', [V1\SamajController::class, 'chapters'])->middleware('optional.auth:sanctum');
        Route::get('/search',             [V1\SearchController::class, 'index']);
        Route::get('/hashtags',           [V1\HashtagController::class, 'index']);
        Route::get('/hashtags/{slug}',    [V1\HashtagController::class, 'show']);
        Route::get('/categories',         [V1\CategoryController::class, 'index']);
        Route::get('/gov-sources',        [V1\GovSourceController::class, 'index']);
        Route::get('/polls',              [V1\PollController::class, 'index']);
        Route::get('/visa/types',         [V1\VisaController::class, 'types']);
        Route::get('/visa/tests',         [V1\VisaController::class, 'quizzes']);
        Route::get('/visa/rules',         [V1\VisaController::class, 'rules']);
        Route::get('/reaction-types',     [V1\ReactionTypeController::class, 'index']);
        Route::get('/custom-fields',      [V1\CustomFieldController::class, 'index']);
        Route::get('/questions',          [V1\QuestionController::class, 'index']);
        Route::get('/questions/{slug}',   [V1\QuestionController::class, 'show']);
        Route::get('/announcements',      [V1\AnnouncementController::class, 'index'])->middleware('optional.auth:sanctum');
        Route::get('/pages',              [V1\PageController::class, 'index']);
        Route::get('/pages/{slug}',       [V1\PageController::class, 'show']);
        Route::get('/pages/{slug}/posts', [V1\PageController::class, 'posts']);
        Route::get('/stories',            [V1\StoryController::class, 'index']);
        Route::get('/stories/{id}',       [V1\StoryController::class, 'show'])->whereNumber('id');
        Route::get('/users/{username}',   [AccountApiController::class, 'profile']);
    });

    // Authenticated routes
    Route::middleware(['auth:sanctum', \App\Http\Middleware\LogApiRequest::class])->group(function () {
        // Device tokens (push notifications)
        Route::post('/device-tokens',    [V1\DeviceTokenController::class, 'register']);
        Route::delete('/device-tokens',  [V1\DeviceTokenController::class, 'unregister']);

        Route::get('/me/visa',           [V1\VisaController::class, 'show'])->middleware('throttle:60,1,visa');
        Route::put('/me/visa',           [V1\VisaController::class, 'save'])->middleware([\App\Http\Middleware\EnsureApiWriter::class, 'throttle:30,1,visa-save']);
        Route::get('/me/visa/analytics', [V1\VisaController::class, 'show'])->middleware('throttle:60,1,visa');
        foreach (['dates', 'goal', 'readiness', 'progress'] as $section) {
            Route::put("/me/visa/{$section}", [V1\VisaController::class, 'saveSection'])->defaults('section', $section)->middleware([\App\Http\Middleware\EnsureApiWriter::class, 'throttle:30,1,visa-save']);
        }
        Route::put('/me/visa/survey/{slug}', [V1\VisaController::class, 'answer'])->middleware([\App\Http\Middleware\EnsureApiWriter::class, 'throttle:30,1,visa-save']);
        Route::delete('/me/visa',        [V1\VisaController::class, 'destroy'])->middleware([\App\Http\Middleware\EnsureApiWriter::class, 'throttle:30,1,visa-save']);
        Route::get('/me/rewards',        [V1\RewardController::class, 'show'])->middleware('throttle:60,1,rewards');

        // Account
        Route::get('/account/me',        [AccountApiController::class, 'me']);
        Route::get('/spam-guard/status', [V1\SpamGuardController::class, 'status'])->middleware('throttle:60,1,spam-status');
        Route::patch('/account/me',      [AccountApiController::class, 'update']);
        Route::post('/account/avatar',   [AccountApiController::class, 'updateAvatar']);
        Route::patch('/account/password',[AccountApiController::class, 'changePassword']);

        // Hashtags
        Route::get('/hashtags-feed',     [V1\HashtagController::class, 'feed']);
        Route::post('/hashtags/{id}/follow', [V1\HashtagController::class, 'follow']);

        // Content the apps create and manage. Uploading a photo while editing uses POST, as PHP needs.
        $writer = \App\Http\Middleware\EnsureApiWriter::class;
        Route::middleware([$writer, 'throttle:60,1,write'])->group(function () use ($writer) {
            Route::get('/me/posts', [V1\PostController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/posts/{id}', [V1\PostController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/posts', [V1\PostController::class, 'store'])->middleware('throttle:settings-posts');
            Route::match(['patch', 'post'], '/posts/{id}', [V1\PostController::class, 'update'])->whereNumber('id');
            Route::delete('/posts/{id}', [V1\PostController::class, 'destroy'])->whereNumber('id');
            Route::get('/me/events', [V1\EventController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/events/{id}', [V1\EventController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/events', [V1\EventController::class, 'store']);
            Route::match(['patch', 'post'], '/events/{id}', [V1\EventController::class, 'update'])->whereNumber('id');
            Route::delete('/events/{id}', [V1\EventController::class, 'destroy'])->whereNumber('id');
            Route::get('/me/recipes', [V1\RecipeController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/recipes/{id}', [V1\RecipeController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/recipes', [V1\RecipeController::class, 'store']);
            Route::match(['patch', 'post'], '/recipes/{id}', [V1\RecipeController::class, 'update'])->whereNumber('id');
            Route::delete('/recipes/{id}', [V1\RecipeController::class, 'destroy'])->whereNumber('id');
            Route::get('/me/samaj', [V1\SamajController::class, 'mine'])->withoutMiddleware($writer);
            Route::post('/samaj', [V1\SamajController::class, 'store']);
            Route::post('/samaj/{slug}/join', [V1\SamajController::class, 'join'])->middleware('throttle:20,1,samaj-join');
            Route::post('/samaj/{slug}/leave', [V1\SamajController::class, 'leave']);
            Route::post('/samaj/{slug}/posts', [V1\SamajController::class, 'storePost'])->middleware('throttle:15,1,samaj-post');
            Route::post('/samaj/{slug}/pin', [V1\SamajController::class, 'togglePin']);
            Route::post('/samaj/{slug}/buddy', [V1\SamajController::class, 'toggleBuddy']);
            Route::post('/samaj/{slug}/notifications', [V1\SamajController::class, 'setNotificationLevel']);
            Route::post('/samaj/{slug}/aid', [V1\SamajController::class, 'storeAidPost'])->middleware('throttle:10,1,samaj-aid');
            Route::post('/samaj/{slug}/aid/{postId}/respond', [V1\SamajController::class, 'respondToAidPost'])->middleware('throttle:20,1,samaj-aid-respond');
            Route::post('/samaj/{slug}/aid/{postId}/resolve', [V1\SamajController::class, 'resolveAidPost']);
            Route::post('/samaj/{slug}/resources', [V1\SamajController::class, 'storeResource'])->middleware('throttle:10,1,samaj-resource');
            Route::post('/samaj/{slug}/resources/{resourceId}/vouch', [V1\SamajController::class, 'vouchResource'])->middleware('throttle:20,1,samaj-resource-vouch');
            Route::post('/samaj/{slug}/chapters', [V1\SamajController::class, 'storeChapter'])->middleware('throttle:10,1,samaj-chapter');
            Route::post('/samaj/{slug}/chapters/{chapterId}/join', [V1\SamajController::class, 'joinChapter'])->middleware('throttle:20,1,samaj-chapter-join');
            Route::post('/samaj/{slug}/chapters/{chapterId}/leave', [V1\SamajController::class, 'leaveChapter']);
            Route::get('/me/questions', [V1\QuestionController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/questions/{id}', [V1\QuestionController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/questions', [V1\QuestionController::class, 'store']);
            Route::match(['patch', 'post'], '/questions/{id}', [V1\QuestionController::class, 'update'])->whereNumber('id');
            Route::delete('/questions/{id}', [V1\QuestionController::class, 'destroy'])->whereNumber('id');
            Route::post('/announcements/{id}/dismiss', [V1\AnnouncementController::class, 'dismiss'])->whereNumber('id')->middleware('throttle:60,1,announcement');
            Route::get('/me/newsletter', [V1\NewsletterController::class, 'show'])->withoutMiddleware($writer);
            Route::put('/me/newsletter', [V1\NewsletterController::class, 'update'])->withoutMiddleware($writer)->middleware('throttle:20,1,newsletter-pref');
            Route::get('/me/custom-fields', [V1\CustomFieldController::class, 'mine'])->withoutMiddleware($writer);
            Route::put('/me/custom-fields', [V1\CustomFieldController::class, 'updateMine'])->middleware('throttle:20,1,custom-fields');
            Route::get('/me/tickets', [V1\SupportTicketController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/tickets/{id}', [V1\SupportTicketController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/tickets', [V1\SupportTicketController::class, 'store'])->middleware('throttle:10,1,ticket');
            Route::post('/tickets/{id}/replies', [V1\SupportTicketController::class, 'reply'])->whereNumber('id')->middleware('throttle:20,1,ticket-reply');
            Route::get('/me/pages', [V1\PageController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/page-conversations', [V1\PageMessageController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/pages/{id}/conversation', [V1\PageMessageController::class, 'thread'])->withoutMiddleware($writer)->whereNumber('id');
            Route::get('/pages/{id}/inbox', [V1\PageMessageController::class, 'inbox'])->withoutMiddleware($writer)->whereNumber('id');
            Route::get('/page-conversations/{id}', [V1\PageMessageController::class, 'conversation'])->withoutMiddleware($writer)->whereNumber('id');
            Route::middleware(['readonly.forbid', 'throttle:20,1,page-message'])->group(function () {
                Route::post('/pages/{id}/messages', [V1\PageMessageController::class, 'send'])->whereNumber('id');
                Route::post('/page-conversations/{id}/messages', [V1\PageMessageController::class, 'reply'])->whereNumber('id');
            });
            Route::get('/me/pages/{id}', [V1\PageController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/pages', [V1\PageController::class, 'store']);
            Route::match(['patch', 'post'], '/pages/{id}', [V1\PageController::class, 'update'])->whereNumber('id');
            Route::delete('/pages/{id}', [V1\PageController::class, 'destroy'])->whereNumber('id');
            Route::get('/me/stories', [V1\StoryController::class, 'mine'])->withoutMiddleware($writer);
            Route::get('/me/stories/{id}', [V1\StoryController::class, 'mineShow'])->withoutMiddleware($writer)->whereNumber('id');
            Route::post('/stories', [V1\StoryController::class, 'store']);
            Route::match(['patch', 'post'], '/stories/{id}', [V1\StoryController::class, 'update'])->whereNumber('id');
            Route::delete('/stories/{id}', [V1\StoryController::class, 'destroy'])->whereNumber('id');
            Route::post('/questions/{id}/answers', [V1\QuestionController::class, 'answer'])->whereNumber('id');
            Route::patch('/answers/{id}', [V1\QuestionController::class, 'updateAnswer'])->whereNumber('id');
            Route::delete('/answers/{id}', [V1\QuestionController::class, 'destroyAnswer'])->whereNumber('id');
            Route::post('/pages/{id}/posts', [V1\PageController::class, 'storePost'])->whereNumber('id');
            Route::delete('/page-posts/{id}', [V1\PageController::class, 'destroyPost'])->whereNumber('id');
        });

        // Social graph
        Route::post('/users/{id}/follow',[AccountApiController::class, 'follow']);

        // Comments System
        Route::apiResource('comments', \App\Core\Http\Controllers\CommentController::class);
        Route::get('/commentable-comments', [\App\Core\Http\Controllers\CommentController::class, 'forCommentable']);
        Route::post('/comments/{comment}/restore', [\App\Core\Http\Controllers\CommentController::class, 'restore']);

        // Notifications
        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/',                              [\App\Core\Http\Controllers\NotificationController::class, 'index'])->name('index');
            Route::get('/unread-count',                  [\App\Core\Http\Controllers\NotificationController::class, 'unreadCount'])->name('unread-count');
            Route::post('/mark-as-read',                 [\App\Core\Http\Controllers\NotificationController::class, 'markAsRead'])->name('mark-as-read');
            Route::delete('/{ids}',                      [\App\Core\Http\Controllers\NotificationController::class, 'destroy'])->name('destroy');
            Route::post('/delete-all',                   [\App\Core\Http\Controllers\NotificationController::class, 'deleteAll'])->name('delete-all');
            Route::get('/activity-logs',                 [\App\Core\Http\Controllers\NotificationController::class, 'activityLogs'])->name('activity-logs');
            Route::get('/activity-logs/{notifType}',     [\App\Core\Http\Controllers\NotificationController::class, 'activityLogsByType'])->name('activity-logs-by-type');
        });

        // Notification Subscriptions (Preferences)
        Route::prefix('notification-subscriptions')->name('notification-subscriptions.')->group(function () {
            Route::get('/{user}',    [\App\Core\Http\Controllers\NotificationSubscriptionsController::class, 'index'])->name('index');
            Route::put('/{user}',    [\App\Core\Http\Controllers\NotificationSubscriptionsController::class, 'update'])->name('update');
            Route::post('/{user}/reset', [\App\Core\Http\Controllers\NotificationSubscriptionsController::class, 'reset'])->name('reset');
        });
    });
});
