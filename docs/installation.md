# Installation and server setup

## Install the plugin

Pick one:

- **Shopware Store**: install and activate under *Extensions > Store*.
- **Zip upload**: *Extensions > My extensions > Upload extension*, then install and activate.
- **Composer or Git checkout**: put the plugin in `custom/plugins/shopware-klaviyo` (or require it with Composer) and run

```bash
bin/console plugin:refresh
bin/console plugin:install --activate klavi_overd
bin/console cache:clear
```

`klavi_overd` is the plugin's technical name. Database migrations run on install and on `plugin:update`.

## Server setup: queue worker and scheduled tasks

The plugin sends everything to Klaviyo asynchronously. Event tracking (including Added to Cart and Started Checkout), profile syncs and historical syncs are written as jobs and processed by Symfony Messenger; no storefront request waits for Klaviyo. Two things must run on the server:

1. **A message queue worker.** The plugin's messages are routed to Shopware's `async` transport by default. Run a worker as a supervised long-running process (supervisor or systemd, `autorestart=true`), the same way Shopware documents it:

   ```bash
   bin/console messenger:consume async --time-limit=300 --memory-limit=128M
   ```

   Keep the time limit short (Shopware's examples use 60 to 300 seconds) and let the process manager restart the worker: a fresh process picks up code and configuration changes and releases memory. `--memory-limit` is a graceful stop threshold, not a hard limit; the PHP `memory_limit` still applies. 128M is enough for the plugin's batch jobs, raise it only if workers restart on every historical sync batch. Add `--env=prod` if `APP_ENV` is not set for the process manager's environment.

   Shopware's admin worker (the browser-triggered fallback) is not suitable for stores with this plugin: it only runs while an admin session is open. With a CLI worker in place, disable it:

   ```yaml
   # config/packages/shopware.yaml
   shopware:
       admin_worker:
           enable_admin_worker: false
   ```

2. **The scheduled task runner.** The plugin registers scheduled tasks that turn tracked events into jobs and start the periodic syncs:

   ```bash
   bin/console scheduled-task:run
   ```

   Run it under the same process manager as the worker. The task messages themselves travel through the `async` transport, so the `async` worker is needed even if you give the Klaviyo jobs their own transport (next section).

### Dedicated transport for Klaviyo jobs (recommended for larger stores)

A long historical sync should not delay Shopware's other messages, and a separate worker makes the Klaviyo queue easy to monitor. Define a transport and route everything the plugin dispatches to it with Shopware's `routing_overwrite` (Shopware 6.5.8 or newer, so every 6.6 release). That is two kinds of messages: the job messages, which all extend `Klaviyo\Integration\Async\Message\AbstractBasicMessage` (the overwrite matches subclasses, so one line covers them), and the plugin's seven scheduled tasks, which extend Shopware's `ScheduledTask` and have to be listed one by one:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            klaviyo:
                dsn: "%env(MESSENGER_TRANSPORT_KLAVIYO_DSN)%"
                serializer: messenger.transport.symfony_serializer

shopware:
    messenger:
        routing_overwrite:
            # all Klaviyo job messages
            Klaviyo\Integration\Async\Message\AbstractBasicMessage: klaviyo
            # the plugin's scheduled tasks
            Klaviyo\Integration\Async\Task\ScheduleEventJobsTask: klaviyo
            Klaviyo\Integration\Async\Task\ScheduleFullHistoricalSyncTask: klaviyo
            Klaviyo\Integration\Async\Task\ScheduleFullSubscriberSyncTask: klaviyo
            Klaviyo\Integration\Async\Task\ScheduleFullCustomerOrderSyncTask: klaviyo
            Klaviyo\Integration\Async\Task\ScheduleFullCustomerSubsSyncTask: klaviyo
            Klaviyo\Integration\Async\Task\ExcludedSubscribersSyncScheduledTask: klaviyo
            Klaviyo\Integration\Async\Task\OldJobCleanupScheduledTask: klaviyo
```

```dotenv
# .env.local, same backend as MESSENGER_TRANSPORT_DSN
MESSENGER_TRANSPORT_KLAVIYO_DSN="doctrine://default?auto_setup=false&queue_name=klaviyo"
```

With the tasks routed as well, the `klaviyo` worker handles the whole plugin; the `async` worker is still needed for Shopware itself. Use `routing_overwrite`, not `framework.messenger.routing`: the plugin messages also implement Shopware's `AsyncMessageInterface`, and Symfony's routing sends a message to every matching entry, so a plain routing rule would deliver each job to both `async` and `klaviyo` and process it twice.

Then run a second worker next to the `async` one:

```bash
bin/console messenger:consume klaviyo --time-limit=300 --memory-limit=128M
```

If the `klaviyo` worker is down, its scheduled tasks stay `queued` until Shopware requeues them (`shopware.messenger.scheduled_task.requeue_timeout`, 12 hours by default), so monitor that worker like any other.

Messages that fail three times end up in Shopware's `failed` transport (`messenger:failed:show`). For Klaviyo jobs the job listing is the better place to look: the failure is recorded on the job, with the Klaviyo error message for order events and a pointer to the `od_klaviyo` log for Added to Cart and Started Checkout.

## Check that it works

1. Enter the API keys under *Settings > Extensions > Klaviyo* and save; the keys are validated against Klaviyo on save.
2. Place a test order in the storefront.
3. *Marketing > Klaviyo Job Listing* should show a processed job within a few minutes, and the order appears in the Klaviyo profile's activity feed.

If jobs stay in a pending state, the worker or the scheduled task runner is not running. Job errors are shown per job in the job listing; the log channel `od_klaviyo` (`var/log/od_klaviyo*.log`) has the details.
