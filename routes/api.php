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
    Route::post('/auth/token',    [V1\AuthController::class, 'token'])->middleware('throttle:10,1,sign-in');
    Route::post('/auth/forgot-password', [V1\AuthController::class, 'forgotPassword'])->middleware('throttle:5,10,forgot');
    Route::delete('/auth/token',  [V1\AuthController::class, 'revoke'])->middleware('auth:sanctum');
    Route::get('/auth/me',        [V1\AuthController::class, 'me'])->middleware('auth:sanctum');

    // Public content endpoints (read-only, throttled)
    Route::middleware('throttle:120,1,read')->group(function () {
        Route::get('/posts',              [V1\PostController::class, 'index']);
        Route::get('/posts/{slug}',       [V1\PostController::class, 'show']);
        Route::get('/events',             [V1\EventController::class, 'index']);
        Route::get('/events/{slug}',      [V1\EventController::class, 'show']);
        Route::get('/recipes',            [V1\RecipeController::class, 'index']);
        Route::get('/recipes/{slug}',     [V1\RecipeController::class, 'show']);
        Route::get('/search',             [V1\SearchController::class, 'index']);
        Route::get('/categories',         [V1\ContentController::class, 'categories']);
        Route::get('/questions',          [V1\QuestionController::class, 'index']);
        Route::get('/questions/{slug}',   [V1\QuestionController::class, 'show']);
        Route::get('/users/{username}',   [AccountApiController::class, 'profile']);
    });

    // Authenticated routes
    Route::middleware(['auth:sanctum', \App\Http\Middleware\LogApiRequest::class])->group(function () {
        // Device tokens (push notifications)
        Route::post('/device-tokens',    [V1\DeviceTokenController::class, 'register']);
        Route::delete('/device-tokens',  [V1\DeviceTokenController::class, 'unregister']);

        // Account
        Route::get('/account/me',        [AccountApiController::class, 'me']);
        Route::patch('/account/me',      [AccountApiController::class, 'update']);
        Route::post('/account/avatar',   [AccountApiController::class, 'updateAvatar']);
        Route::patch('/account/password',[AccountApiController::class, 'changePassword']);

        // Creating content
        Route::middleware(['throttle:20,1,write', \App\Http\Middleware\EnsureCanWrite::class])->group(function () {
            Route::post('/posts',                  [V1\ContentController::class, 'storePost']);
            Route::post('/events',                 [V1\ContentController::class, 'storeEvent']);
            Route::post('/recipes',                [V1\ContentController::class, 'storeRecipe']);
            Route::post('/questions',              [V1\QuestionController::class, 'store']);
            Route::post('/questions/{id}/answers', [V1\QuestionController::class, 'answer']);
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
