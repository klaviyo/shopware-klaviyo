# Klaviyo integration for Shopware 6.4

Connects a Shopware 6.4 shop to [Klaviyo](https://www.klaviyo.com/) for email and SMS marketing.

**What it does**

- Tracks customer journey events in Klaviyo: Active on Site, Viewed Product, Added to Cart, Started Checkout, Placed Order, Ordered Product and the order status events Paid, Shipped, Fulfilled, Cancelled and Refunded (including partial payment and shipment).
- Syncs customers and newsletter subscribers to a Klaviyo list, with optional custom field mapping for customers and orders.
- Runs historical syncs of orders, customers and subscribers as background jobs, with a job listing in the administration.
- Provides a Klaviyo XML product feed as a Shopware product export template.
- Supports Back in Stock subscriptions and Klaviyo cookie consent handling.

Everything is configured per sales channel.

## Requirements

- Shopware 6.4.4 or newer, below 6.5
- PHP 7.4 or newer; use the PHP version your Shopware release requires
- A running message queue worker and the Shopware scheduled task runner (see [Installation](docs/installation.md)). Without them only the client-side events reach Klaviyo (see [Tracked events](docs/events.md)).
- A Klaviyo account with a public and a private API key

## Installation

Install from the Shopware Store, or upload the zip under *Extensions > My extensions*, or place the plugin in `custom/plugins/` and run:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate klavi_overd
bin/console cache:clear
```

Details and the required server setup: [docs/installation.md](docs/installation.md).

## Documentation

- [Installation and server setup](docs/installation.md)
- [Configuration](docs/configuration.md)
- [Tracked events](docs/events.md)
- [Background jobs and historical sync](docs/background-jobs.md)
- [Product feed](docs/product-feed.md)
- [Changelog](CHANGELOG.md)

The documentation of earlier versions is kept under [docs/archive/](docs/archive/) for reference only.

## Support

Support for this integration is provided by Klaviyo.

- [Klaviyo's guide to the Shopware integration](https://help.klaviyo.com/hc/en-us/articles/13001662470939) in the Klaviyo Help Center
- [Support request form](https://docs.google.com/forms/d/e/1FAIpQLSf1XykLTgkwa0QZu-3wuuvWQLWVv8k4Rixtae51UiaMmJDVgQ/viewform) for questions and issues with the plugin
