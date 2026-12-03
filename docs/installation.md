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

1. **A message queue worker.** The plugin's messages are routed to Shopware's `default` transport by default. Run a worker as a supervised long-running process (supervisor or systemd, `autorestart=true`), the same way Shopware documents it:

   ```bash
   bin/console messenger:consume default --time-limit=300 --memory-limit=128M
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

   Run it under the same process manager as the worker. The task messages themselves travel through the `default` transport as well.

### Dedicated transport for Klaviyo jobs

Not available on Shopware 6.4. Routing the plugin's messages to their own transport needs Shopware's `shopware.messenger.routing_overwrite` option, which 6.4 does not have, and plain `framework.messenger.routing` cannot be used instead: the plugin messages also implement Shopware's `AsyncMessageInterface`, Symfony's routing sends a message to every matching entry, and each job would be processed twice. On 6.4 run the `default` worker and give it enough capacity for the Klaviyo jobs; the dedicated transport is available from the 6.5 line of this plugin.

Messages that fail three times end up in Shopware's `failed` transport (`messenger:failed:show`). For Klaviyo jobs the job listing is the better place to look: the failure is recorded on the job, with the Klaviyo error message for order events and a pointer to the `od_klaviyo` log for Added to Cart and Started Checkout.

## Check that it works

1. Enter the API keys under *Settings > Extensions > Klaviyo* and save; the keys are validated against Klaviyo on save.
2. Place a test order in the storefront.
3. *Marketing > Klaviyo Job Listing* should show a processed job within a few minutes, and the order appears in the Klaviyo profile's activity feed.

If jobs stay in a pending state, the worker or the scheduled task runner is not running. Job errors are shown per job in the job listing; the log channel `od_klaviyo` (`var/log/od_klaviyo*.log`) has the details.
