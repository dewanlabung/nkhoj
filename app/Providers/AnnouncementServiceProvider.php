<?php

namespace App\Providers;

use App\Domains\Announcement\Services\AnnouncementService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AnnouncementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Share $announcements with the layout for each request.
        // Register this provider in bootstrap/providers.php (Laravel 11).
        View::composer('layouts.app', function ($view) {
            $view->with('announcements', app(AnnouncementService::class)->visibleFor(request()));
        });
    }
}
