# Isolation on Shared Hosting (Modular Monolith)

This project is a modular monolith with Domains under `app/Domains/`:
- Account
- Blog
- QnA (forum / questions)
- Support
- and others

True microservices are not practical on shared hosting. Instead we improve isolation inside one app.

## 1. Queues via Cron (recommended)

Queue driver is already `database` by default (`config/queue.php`).

### Setup

1. Make sure the `jobs` and `failed_jobs` tables exist:
   ```bash
   php artisan queue:table
   php artisan migrate
   ```

2. Add a cron job (every minute) in your hosting panel (cPanel, etc.):
   ```bash
   * * * * * cd /path/to/your/project && php artisan schedule:run >> /dev/null 2>&1
   ```

3. The scheduler already runs several commands. Queue workers are added below.

### Named queues for isolation

Use different queues so you can process them independently:
- `default`
- `blog`
- `qna`
- `support`
- `account`
- `notifications`

In a Job class:
```php
public $queue = 'qna';
```

or
```php
SomeJob::dispatch()->onQueue('qna');
```

### Processing queues from cron

Add these to `routes/console.php` (already done if you pulled the latest):

```php
Schedule::command('queue:work --queue=blog,default --stop-when-empty --max-jobs=20 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('queue:work --queue=qna --stop-when-empty --max-jobs=20 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('queue:work --queue=support,account,notifications --stop-when-empty --max-jobs=20 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();
```

`--stop-when-empty` is important on shared hosting so the process exits and does not stay running.

You can also create separate cron entries for each queue if your host allows it.

## 2. Safe cross-domain calls

Use `App\Core\DomainCall` so a failure in one domain does not crash the whole request:

```php
use App\Core\DomainCall;

$questions = DomainCall::safe(
    fn () => app(SomeQnAService::class)->getRecent(),
    fallback: [],
    domain: 'QnA'
);
```

If QnA throws, the page still loads with an empty list and the error is logged.

## 3. Domain boundaries

- Keep controllers thin.
- Put business logic in Domain Services / Actions.
- Avoid direct model queries from one domain into another when possible.
- Prefer events + listeners for side effects (they can be queued).

## 4. Quick checklist for shared hosting

- [ ] `QUEUE_CONNECTION=database` in `.env`
- [ ] Cron running `schedule:run` every minute
- [ ] Jobs use specific queues (`blog`, `qna`, etc.)
- [ ] Cross-domain calls wrapped with `DomainCall::safe()`
- [ ] `APP_DEBUG=false` in production
- [ ] Failed jobs monitored (`php artisan queue:failed`)

This gives you practical isolation: if the QnA queue or a QnA call fails, Blog and Account continue working.
