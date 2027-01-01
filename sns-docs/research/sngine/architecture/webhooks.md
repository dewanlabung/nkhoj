# Webhooks (Sngine v5.1) — Reverse-Engineering Notes

Scope: the `webhooks/` directory, and a workspace-wide search for inbound
payment-gateway callback handlers (Stripe, PayPal, CCBill, CoinPayments,
2Checkout, Authorize.Net, Verotel/FlexPay, Shift4, Iyzico, Cashfree — all
present as dependencies in `composer.json`).

## 1. What is actually in `webhooks/`

**Verified: `webhooks/` contains exactly one file, `index.html`, which is
0 bytes.** There are no PHP handler files, no routing, no subdirectories.
This is the same pattern used elsewhere in the codebase purely to stop a
web server from rendering a directory listing (identical empty
`index.html` placeholders exist in `apis/node/`, `includes/`, `content/`,
and several other directories) — it carries **zero functional code**. Any
assumption that `webhooks/<gateway>.php` endpoints exist should be treated
as false for this snapshot of the source.

## 2. Where payment-gateway logic actually (partially) lives — and where
it's conspicuously absent

- `cronjob.php` contains one gateway-specific task,
  `cronjob_task('Authorize.net', function () { ... })` (`cronjob.php:98`) —
  i.e. Authorize.Net subscription status is **polled** on a schedule, not
  pushed via webhook.
- `ccbill_status.php` (root, read in full) is a thin page controller that
  calls `ccbill_get_payment()` to render a "payment pending/complete" status
  page to the *user's browser* after a redirect back from CCBill — this is
  a **return-URL / redirect-back page**, not a server-to-server webhook
  receiver (no signature verification, no raw POST body parsing visible in
  this file; it reads from the DB via `ccbill_get_payment()`, implying the
  actual payment confirmation was recorded by something else, elsewhere).
- `payment_status.php` (root, read in full) is a generic
  pending/failure landing page for *any* gateway's return redirect — again
  user-facing, not an inbound notification endpoint.
- Notification *types* clearly tied to gateway outcomes do exist end-to-end
  in the notification system (`ccbill_complete`, `ccbill_failed`,
  `coinpayments_complete`, `bank_transfer_approved/declined`,
  `wallet_withdrawal_approved/declined`, `package_renewed`,
  `package_renewal_failed`, `package_renewal_stopped` — see
  `notifications-realtime.md` §2), confirming these events *are* raised
  somewhere in the running system — but the code path that raises them
  (presumably by receiving and verifying an inbound gateway webhook/IPN)
  was **not found anywhere in the scanned `sngine/` tree** (every PHP file
  outside `vendor/` was searched for `constructEvent`, `IPN`,
  `notify_url`, `callback_url`, gateway-specific function name prefixes
  such as `stripe_`/`paypal_`/`ccbill_`/`coinpayments_`, and the literal
  string `webhook` — the only hits inside first-party code were
  `install.php`'s schema comments and admin-settings labels, not handler
  logic).
- Strong corroborating evidence for *why*: `sockets/php/loader.php:28`
  conditionally requires `includes/functions-payments.php` **only if the
  file exists** (`if (is_file(ABSPATH . 'includes/functions-payments.php'))`),
  and that file **does not exist** in this codebase
  (`includes/functions-payments.php: No such file or directory`, confirmed
  by direct filesystem check). Additionally, `settings.php:647` gates the
  CoinPayments admin screen behind `licence_module_installed() &&
  method_exists($user, 'get_coinpayments_transactions')` — a runtime
  capability check, not a plain feature flag — strongly suggesting that the
  **payment-gateway integration layer (including whatever receives
  Stripe/PayPal/CCBill/CoinPayments/2Checkout/etc. server callbacks) is a
  separately licensed/distributed module** that is not part of this source
  tree, and is expected to be unlocked/downloaded through Sngine's own
  licensing/update mechanism (`includes/functions-updates.php`,
  `updates_check_due()` referenced from `cronjob.php:161`) rather than
  shipped in the base package.
- The `webhooks/` directory's naming (plural, generic — not
  `webhooks/stripe.php` etc.) is consistent with it being the **reserved
  mount point** that the (absent) payments module would populate with
  per-gateway endpoint files once installed, rather than a currently-dead
  feature.

## 3. Composer dependencies present but with no first-party integration
code found in this tree

All of the following are declared in `composer.json` (confirmed) yet have
**no corresponding first-party PHP file** (outside `vendor/`) calling into
their SDKs for webhook/IPN handling:

- `stripe/stripe-php` ^17.5
- `authorizenet/authorizenet` ^2.0 (polled via cron, not webhooked — see §2)
- `2checkout/2checkout-php` ^0.4.0
- `verotel/flexpay-php-client` ^5.1
- `shift4/shift4-php` ^4.0
- `cashfree/cashfree-pg` 4.3.10
- `iyzico/iyzipay-php` ^2.0

(`agora-token-builder`, `livekit-server-sdk`, and `twilio/sdk` **are** wired
up, but for call signaling — see `messaging.md` §5 — not payments.)

**Assumption, not verified**: these libraries and the `webhooks/` directory
are almost certainly populated by Sngine's commercial "Monetization"/
payment-gateways add-on module, consistent with the `licence_module_installed()`
gate observed above. This could not be confirmed further without access to
that module's source, which is out of scope (and possibly out of license)
for this workspace.

## 4. Laravel equivalent

- Treat `webhooks/` as a genuine routing namespace from day one:
  `routes/webhooks.php` with one controller per gateway
  (`StripeWebhookController`, `PayPalWebhookController`, etc.), each
  verifying its own signature (`Stripe\Webhook::constructEvent`, PayPal's
  webhook-signature verification API, CCBill's shared-secret digest, etc.)
  **before** touching the database — Sngine's apparent approach of doing
  this work in a separately licensed, undocumented-in-this-tree module is
  an anti-pattern to avoid; webhook handling should be first-party,
  auditable, and covered by tests from the start.
- Normalize every gateway's callback into one internal event bus
  (`PaymentCompleted`, `PaymentFailed`, `SubscriptionRenewed`,
  `SubscriptionRenewalFailed`, `WithdrawalApproved`, etc.) dispatched from
  each gateway controller — this is exactly the set of outcomes Sngine's
  notification catalogue already proves are needed (`ccbill_complete`,
  `package_renewed`, `wallet_withdrawal_approved`, ...), so the event names
  can be lifted directly from `notifications-realtime.md` §2's catalogue.
  Each event then drives the Laravel Notification classes described there
  — one webhook receipt fans out to in-app + push + email exactly like
  `post_notification()` does today, but through a typed event instead of a
  raw associative array.
- For gateways that only support polling/return-URL confirmation
  (Sngine's Authorize.Net cron task is evidence this is sometimes
  unavoidable), keep a scheduled job (`artisan schedule`) rather than
  relying on a webhook that may never arrive, but prefer true webhooks
  wherever the gateway supports them (Stripe, PayPal, CCBill, CoinPayments
  all do) to avoid the latency and load of polling.
- Always verify signatures and use idempotency keys (store the gateway's
  event/transaction id with a unique constraint) before applying financial
  side effects — defend against webhook replay, which the "return URL as
  confirmation" pattern seen in `ccbill_status.php`/`payment_status.php` is
  especially vulnerable to if those pages (rather than a verified
  server-to-server callback) are ever the sole source of truth for marking
  a payment complete.
