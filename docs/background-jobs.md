# Background jobs and historical sync

All queued work runs through the embedded OdScheduler bundle (`src/Od/Scheduler`): a job table, a Symfony Messenger handler per job type, and the *Marketing > Klaviyo Job Listing* page in the administration. A job can be parent of child jobs; a historical sync is one parent job with a child per batch.

## Job listing

Each row shows the job type, state (pending, running, succeeded, partially succeeded, failed), timestamps and a message log. Failed jobs can be rescheduled from the row's context menu; *Show messages* opens the log. Rescheduling resends a historical sync batch. It does not resend a failed order event job: the queued order events are removed after the first attempt, so order events that could not be sent have to be sent again with an order history sync. For order events the log contains the Klaviyo API error; for Added to Cart and Started Checkout it only says that the sync failed, and the reason is in the `od_klaviyo` log. Old jobs are deleted by the daily cleanup task when *Enable cleanup of old jobs* is on.

Event tracking shows up as a *Scheduled Events Sync* parent job per run of the events processing task, with one child job per batch and event family: *Order Events Sync Operation*, *Cart Events Sync Operation* (Added to Cart) and *Started Checkout Events Sync Operation*. The parent takes its state from its children, so a parent can end as succeeded while its own messages report dropped events; read the messages, not only the state.

## Retries for Added to Cart and Started Checkout

Added to Cart and Started Checkout events are stored in the tables `klaviyo_job_cart_request` and `klaviyo_job_started_checkout_request` until they are delivered. Each run of the events processing task claims the due rows in batches of 100 and schedules a child job per batch; a child job sends the events one by one, deletes the rows that Klaviyo accepted and leaves the rest. A row that could not be sent is tried again after 10 minutes, then 30 minutes, 2 hours and 6 hours, so at most 5 attempts; after the fifth failure, or 24 hours after the event, the row is dropped. Every failed and every dropped event is reported as an error message on the job and logged to the `od_klaviyo` channel. Rows stay reserved for an hour while a job has them, so no second job picks them up in the meantime. Rows claimed by a job that never ran are claimed again after that hour without using up an attempt; if a job started sending and then died, the attempt counts.

Delivery is not instant: the client waits a second between requests, so a full batch of 100 events takes close to two minutes, and a Klaviyo outage shows as the same events reappearing on later runs with a growing attempt count. Each event carries a `unique_id`, so Klaviyo keeps only one copy if an event is delivered twice.

## Scheduled tasks

| Task | Default interval | Purpose |
|---|---|---|
| `klaviyo.tracking_integration.schedule_events_processing` | 5 min | Turns tracked events into jobs. This is the one that makes event tracking work. |
| `klaviyo.job.full_subscriber_sync_processing` | 11 min | Periodic subscriber sync after the initial one |
| `klaviyo.job.full_customer_subs_sync_processing` | 8 min | Customers without subscription (if enabled) |
| `klaviyo.job.full_customer_order_sync_processing` | 8 min | Customers without orders (if enabled) |
| `klaviyo.job.full_historical_sync_processing` | 11 min | Historical events sync batches |
| `klaviyo.job.excluded_subscribers_sync.task` | daily | Pulls Klaviyo unsubscribes into Shopware (if enabled) |
| `klaviyo.job.cleanup.task` | daily | Deletes old jobs (if enabled) |

`bin/console scheduled-task:list` shows them with their next run; the intervals live in the `scheduled_task` table.

## Historical sync

From the *Historical sync* tab you can start two one-off syncs, each optionally limited to a from/till date:

- **Order history**: re-sends Placed Order and the order status events for existing orders, creating the customer profiles on the way. With *Enable Synchronization Customers Without Orders* it also sends profiles for customers who never ordered.
- **Subscribers**: subscribes existing newsletter recipients to the configured list. With *Enable Synchronization Customers Without Subscription* it also sends profiles for customers who are not subscribed.

A sync is split into batches; progress is visible in the job listing. Large stores should expect a first full sync to take hours because of Klaviyo's API rate limits. Do not restart a sync that is merely slow; check the job messages first.

Errors never block the shop. A failed Klaviyo call is logged to the `od_klaviyo` channel and shown on the job, and the job can be rescheduled. Requests to Klaviyo give up after 5 seconds to connect and 10 seconds in total, so an unreachable Klaviyo holds a worker for seconds, not minutes.
