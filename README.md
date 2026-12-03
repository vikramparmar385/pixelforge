# Pixelforge image generator

A Laravel 13 + Vue + Inertia app that sends image generations to the Pixelforge API,
charges users Pixelforge's cost plus 25%, and shows each generation's live status,
estimated and actual cost.

**Live:** https://pixelforge-csgc.onrender.com (free tier, so the first visit after a
quiet spell can take a minute or two to wake up).

## Running it locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
# set PIXELFORGE_API_KEY and PIXELFORGE_WEBHOOK_SECRET in .env
composer run dev            # app, queue worker and Vite
php artisan schedule:work   # runs the webhook safety-net poller every minute
php artisan test
```

Webhooks need a public URL: `cloudflared tunnel --url http://127.0.0.1:8000`, then set
`https://<tunnel>/webhooks/pixelforge` as the key's webhook URL.

## How it works

1. The form saves the generation as `pending` and queues `SubmitGeneration`.
2. The job sends it to Pixelforge and retries on 429 or 503 responses (see below).
3. Pixelforge's webhooks, a poller for lost webhooks, and the job's own response all
   pass the generation object to **one** place, `ApplyGenerationSnapshot`, which moves
   the status forward and writes the charge.

## Decisions

**Money: integer nanodollars.** Pixelforge's costs are exact to 9 decimal places, so I
store every amount as a `bigint` of nanodollars ($1 = 10⁹) and do all maths with
integers. The provider cost is never rounded, so it matches `GET /v1/usage` exactly.
The user's charge is `ceil(cost × 1.25)`, rounded up to the nanodollar, so we never
undercharge, and overcharge by less than $0.000000001. I rejected rounding to cents
because on a cheap generation it turns the 25% markup into 40–70%. Amounts are shown
to 4 decimal places, with the exact value on hover. See `app/Support/Money.php` and
`app/Services/Pricing.php`.

**Charges live in a ledger.** `credit_transactions` has a unique index on
`(generation_id, type)`, so the database itself refuses a second charge for a generation.

**Duplicate webhooks never charge twice (idempotency).** I used three layers, each with
its own job:

1. The `evt_` id is inserted with `insertOrIgnore` in the **same transaction** that applies
   the event. A redelivery inserts nothing and stops there. If applying fails, the event
   row rolls back too, we return 500, and Pixelforge's retry starts clean.
2. The charge is written only on the status change _into_ `succeeded`, under a row lock.
   This covers what event ids can't: the poller and a webhook both reporting the same
   success.
3. The ledger's unique index catches any bug in the first two.

**Stale or out-of-order events (a separate problem).** A retried `generation.processing`
can arrive after `generation.succeeded` with a _different_ event id, so deduplication
can't catch it. I rank statuses (`pending < queued < processing < succeeded/failed`)
and apply a snapshot only if it moves the status forward. Every event carries the full
generation, so skipping one loses nothing. I rejected comparing timestamps because
they're only accurate to the second, and poll results have none.

**Rate limits, concurrency limits, overloads.** Submitting happens in a queued job, not
in the user's request, because only 3 generations can be in flight per _account_, across
all users and environments. On 429 or 503 the job waits for the longer of `Retry-After`
and a doubling backoff (capped at 60s), for up to 15 minutes, sending the same
`Idempotency-Key` (our generation's UUID) every time. A retry after a timeout therefore
can't create a second generation that also gets billed. `daily_limit_exceeded`,
`content_policy_violation` and validation errors fail straight away, free of charge.
I used the UUID instead of the auto-increment id because idempotency keys are
account-wide, and local and production would otherwise both send `"1"`.

**Lost webhooks.** `generations:reconcile` runs every minute. It fetches up to 10
generations that have been `queued` or `processing` without a change for 2 minutes.

**Matching webhooks to generations.** By our UUID in `metadata`, because a webhook can
arrive before the submit job has stored Pixelforge's id.

## Choices and limitations

- **The estimate is a range.** It covers the lowest to highest possible tokens (text ±15%,
  min to max reasoning), calculated on the server so the pricing maths exists once.
- **Email verification is off.** There's no mail provider, so users could never verify.
- **Images are not stored.** Pixelforge's URLs expire after 24h, which the brief allows.
- **Edge case:** if every submit attempt for 15 minutes fails at the network level, but
  one of them actually reached Pixelforge, we mark the generation failed while Pixelforge
  completes and bills it. Idempotent replays make this very unlikely, and the poller
  doesn't look at failed generations.
- **Hosting is Render's free tier** (`Dockerfile`, `render.yaml`). It has no background
  workers, so `docker/start.sh` runs the queue worker and scheduler in the web container.
  The instance sleeps after 15 idle minutes. A webhook that arrives while it is waking
  up may time out, and Pixelforge's retries (10s, 30s, 2m, …) deliver it once it's
  awake. The built-in PHP server is fine for a demo, not for real traffic.
- **SQLite locally, Postgres in production.** SQLite ignores `SELECT … FOR UPDATE`, so it
  runs transactions in `IMMEDIATE` mode, which serialises writers the same way.

## Not done, and what I'd do next

- **Admin report** (stretch goal): spend, provider cost and profit per day and per user.
  The data is already there: provider cost is on `generations` and charges are in the
  ledger. Days should be grouped by `completed_at` in UTC, because that's how
  `/v1/usage` bills.
- **Balances** (stretch goal): a purchase is a positive ledger row, the balance is
  `SUM(amount)`, and the submit check would reserve the top of the estimate.
- **Store images** in object storage so they outlive Pixelforge's 24h URLs.
- **Move off the free tier** to a separate queue worker and a proper web server.

## How I built this

I built this with an AI coding assistant. The design decisions above are mine.
