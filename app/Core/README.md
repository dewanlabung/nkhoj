# Core Helpers

## DomainCall

Safe wrapper for cross-domain calls so a failure in one domain (QnA, Support, etc.) does not crash the whole request.

```php
use App\Core\DomainCall;

$result = DomainCall::safe(
    fn () => $someService->doSomethingRisky(),
    fallback: [],
    domain: 'QnA'
);
```

See `SHARED_HOSTING_ISOLATION.md` in the project root for the full shared-hosting isolation guide (queues via cron, named queues, etc.).
