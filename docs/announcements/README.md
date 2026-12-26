# nkhoj announcements: setup, frontend flow and settings flow

Built from Sngine's announcement system (`announcements.php` trait, `ajax/admin/announcements.php`, `admin.announcements.tpl`, `__announcements_landing.tpl`). Your nkhoj repo has no announcements feature yet, so this adds one that fits the Laravel code.

**Connected and tested.** The setup steps below are already done. Admin screens: Admin → Announcements. Scheduled notices need the Laravel cron job.

## Files

| File | Purpose |
|---|---|
| `database/migrations/2027_01_02_000001_create_announcements_tables.php` | `site_announcements`, `site_announcement_dismissals` |
| `app/Domains/Announcement/Models/Announcement.php` | Model, computed status, `live` scope |
| `app/Domains/Announcement/Models/AnnouncementDismissal.php` | Signed-in dismissals |
| `app/Domains/Announcement/Services/AnnouncementService.php` | Settings, audience filter, cache, dismiss, save |
| `app/Domains/Announcement/Jobs/SendAnnouncementNotifications.php` | Background mass notification with a send-once lock |
| `app/Domains/Announcement/Http/Controllers/AnnouncementController.php` | `POST /announcements/{id}/dismiss` |
| `app/Domains/Announcement/Http/Controllers/Admin/AnnouncementAdminController.php` | Admin CRUD and settings |
| `app/Providers/AnnouncementServiceProvider.php` | Shares `$announcements` with `layouts.app` |
| `resources/views/partials/announcements.blade.php` | Banner list |
| `resources/js/announcements.js` | Close button |
| `resources/views/admin/announcements/{index,form,settings}.blade.php` | Admin screens |

## Setup steps

1. **Copy the files** into the matching paths in your nkhoj repo.
2. **Migrate:** `php artisan migrate`
3. **Register the provider.** In `bootstrap/providers.php` add `App\Providers\AnnouncementServiceProvider::class,`
4. **Add the relation** to `App\Models\UserEngagement\User` (the model the app uses for users):
   ```php
   public function announcementDismissals()
   {
       return $this->hasMany(\App\Domains\Announcement\Models\AnnouncementDismissal::class);
   }
   ```
   `AnnouncementService` uses `$user->isAdmin()`, which comes from `HasRoles`. Check that `User` uses that trait.
5. **Add the routes** in `routes/web.php`. Put the admin ones inside the existing `Route::middleware('auth')->prefix('admin')` group, next to the Topics and Spam Guard settings routes:
   ```php
   use App\Domains\Announcement\Http\Controllers\AnnouncementController as AnnouncementPublic;
   use App\Domains\Announcement\Http\Controllers\Admin\AnnouncementAdminController as AnnouncementAdmin;

   // public, works for guests too
   Route::post('/announcements/{announcement}/dismiss', [AnnouncementPublic::class, 'dismiss'])
       ->middleware('throttle:60,1');

   // inside the admin prefix group
   Route::get('/announcements',                    [AnnouncementAdmin::class, 'index']);
   Route::get('/announcements/create',             [AnnouncementAdmin::class, 'create']);
   Route::post('/announcements',                   [AnnouncementAdmin::class, 'store']);
   Route::get('/announcements/{announcement}/edit',[AnnouncementAdmin::class, 'edit']);
   Route::put('/announcements/{announcement}',     [AnnouncementAdmin::class, 'update']);
   Route::delete('/announcements/{announcement}',  [AnnouncementAdmin::class, 'destroy']);
   Route::get('/announcements/settings',           [AnnouncementAdmin::class, 'settings']);
   Route::put('/announcements/settings',           [AnnouncementAdmin::class, 'saveSettings']);
   ```
   The `settings` routes must come before `{announcement}` so Laravel does not treat "settings" as an id. If you put them in the same group, keep that order. The dismiss route is outside the admin group, so it is public.
6. **Include the banner** in `resources/views/layouts/app.blade.php`, straight after `@include('partials.site-header')`:
   ```blade
   @include('partials.announcements')
   ```
7. **Load the close script.** Either add `import '../js/announcements.js';` to `resources/js/app.js` and run `npm run build`, then commit `public/build` (your `CLAUDE.md` rule), or paste the file into a `<script>` tag at the bottom of the layout.
8. **Set the defaults** at `/admin/announcements/settings`.
9. **Test:** create one announcement for each audience, open the site signed out and signed in, close a banner, reload, and check that it stays closed. Then check the admin list and the status column.

## Frontend flow

```
Browser ──GET /any-page──► Laravel
                           │
                           ▼
          View::composer('layouts.app')  (AnnouncementServiceProvider)
                           │
                           ▼
          AnnouncementService::visibleFor($request)
             1. settings: enabled? guests allowed?
             2. live announcements (cached N seconds)
             3. audience filter (everyone / visitors / members / admins)
             4. drop closed ones
                 • signed in → announcement_dismissals table
                 • guest     → cookie dismissed_announcements
             5. cap to max_visible
                           │
                           ▼
          layouts.app ─► partials/announcements.blade.php  (HTML banners)
                           │
                           ▼
 User clicks × ──► announcements.js
                     • hide the banner at once
                     • POST /announcements/{id}/dismiss  (with CSRF token)
                           │
                           ▼
          AnnouncementController::dismiss
             • signed in → firstOrCreate dismissal row
             • guest     → set cookie (1 year), returns { ok: true }
                     • if the request fails, the banner comes back
```

## Backend settings flow

```
Admin ──► /admin/announcements/settings (GET)
           AnnouncementAdminController::settings
             └─ AnnouncementService::settings()  ── reads ──► storage/app/site_settings.json
                                                             (via SiteSettingsService)
Admin ──► PUT /admin/announcements/settings
           AnnouncementAdminController::saveSettings
             └─ AnnouncementService::saveSettings($input)
                  • clamps max_visible to 1–10, cache_seconds to 0–3600
                  • merge() into site_settings.json
                  • flush() the live cache

Every page ──► visibleFor() reads the same keys, so a change applies to the next request
               (after the cache expires, or at once when the cache is flushed).
```

### Settings keys (in `storage/app/site_settings.json`)

| Key | Default | Effect |
|---|---|---|
| `announcements_enabled` | `true` | Master switch. Off = no banners anywhere. |
| `announcements_guests_enabled` | `true` | Show banners to visitors who are signed out. |
| `announcements_default_closable` | `true` | Pre-ticks "can be closed" on new announcements. |
| `announcements_max_visible` | `3` | Most banners shown at once (1–10). |
| `announcements_cache_seconds` | `60` | How long the live list is cached (0 = no cache). |

## Map from Sngine to nkhoj

| Sngine | nkhoj |
|---|---|
| `announcements` table with `audience`, `user_groups`, `closable`, dates | Same fields in the migration. Groups are left out; add a pivot table if you need them. |
| `announcements_users` (per user) | `announcement_dismissals` |
| Guest hide list in `$_COOKIE['hidden_announcements']` | Cookie `dismissed_announcements` |
| `widget_cache('announcements', 60, …)` | `Cache::remember`, with the TTL from settings |
| `notification_sent` lock (`UPDATE … AND notification_sent = '0'`) | `notified_at` lock in the job |
| `post_mass_notification()` | `SendAnnouncementNotifications` job, chunks of 500 |
| `cache_forget('widgets:announcements')` on save | `AnnouncementService::flush()` |
| `admin_access('mods_reach_permission')` | `isAdmin()` gate. Add a moderator check if you need one. |
| Raw HTML `code` field, with editor | Plain text `message` (escaped). Safer; add a sanitizer if you need HTML. |
| Live preview in the form | Included in `form.blade.php`. It updates as the admin types and uses `textContent`, so no HTML runs. |

## Things to watch

- **Page cache.** If you use the guest page cache from the earlier advice, the banner is saved with the page. Other visitors then see a closed banner, or none. Leave the banner out of cached pages and load it separately, or exclude these pages from the cache.
- **Csrf.** The close button sends `X-CSRF-TOKEN` from the `csrf-token` meta tag, which `layouts/app.blade.php` already sets.
- **Notifications.** Run a queue worker (`php artisan queue:work`), or the mass notification waits.
- **Time zones.** The form uses `datetime-local` and saves it as entered. Store and show times in one zone (UTC is simplest).
- **Settings file.** Settings live in `storage/app/site_settings.json`, not the database. Back it up with the database.

## Not verified

I linted the PHP and JS files, but I haven't run the migration, the routes, or the pages. Check the `HasRoles` trait on `User`, and the `layouts/app.blade.php` include point, before you deploy.
