# Change Log
## [1.26.0] - 2026-12-01
### Added
- **Added** Klaviyo's `locale` profile attribute to customer profiles. The customer's language is now sent as `locale` in addition to the existing `language` custom property.
- **Added** retries for "Added to Cart" and "Started Checkout" events: an event that cannot be sent (Klaviyo unreachable, rate limited or rejecting the request) is retried up to 5 times with increasing waits (10 minutes, 30 minutes, 2 hours, 6 hours) and is dropped after 5 attempts or 24 hours. Failed and dropped events are reported on the background jobs.
- **Added** the database table `klaviyo_job_started_checkout_request` and the columns `attempts` and `next_attempt_at` on `klaviyo_job_cart_request`. Both are created by migrations during the plugin update.
- **Added** up-to-date plugin documentation in `docs/` (installation, configuration, events, background jobs and product feed).

### Changed
- **Changed** the "Started Checkout" event to be sent in the background instead of while the checkout confirmation page loads. The page no longer waits for Klaviyo.
- **Changed** the "Added to Cart" event to be sent in the background instead of during the add-to-cart request, including the events sent when a guest registers during checkout.
- **Changed** "Started Checkout" and order events to be sent through the same queue, so a stopped worker no longer leaves Klaviyo with a checkout but no order.
- **Changed** both events to require a running message consumer and scheduled task runner, like the order, customer and subscriber events already do. Restart running workers after the update.
- **Changed** the timeouts for requests to Klaviyo from 30 seconds to 5 seconds (connect) and 10 seconds (request), so an unreachable Klaviyo no longer holds up the background worker for long.

### Fixed
- **Fixed** order events sending the order line item ID instead of the product ID as `ProductID` in `Items` when "Product identification field mapping" is set to Product ID. Line items without a product fall back to the product number. Flows or segments that matched on the old (incorrect) values need to be checked.
- **Fixed** the "Partially Shipped Order" event being queued twice for one delivery state change. Klaviyo already received it only once.

### Removed
- **Removed** the outdated `CHANGELOG_DE.md`, `CHANGELOG_EN.md` and `src/Resources/doc/` files from the plugin; they are kept under `docs/archive/`.
- **Removed** the unused `bitbucket-pipelines.yml`, `composer.lock`, the empty `dependencies/` folder and its `repositories` entry in `composer.json`.
- **Removed** the stale, unused file `src/Resources/public/administration/js/klaviyo-integration-plugin.js`.

## [1.25.0] - 2026-10-27
### Added
- **Added** optional date range (from/till) for the subscriber historical sync, matching the order sync.
- **Added** the cookie `klaviyo_identified`, a pseudonymous marker (a hash of the customer or subscriber id) that tells the storefront whether an identity can be loaded. It is only set after Klaviyo cookie consent and is listed in the "Klaviyo Cookies" consent group. Shops using Shopware's consent banner show it once more to returning visitors after the update.
### Changed
- **Changed** the admin settings page into tabs: Credentials, Cookie consent, Tracking, Mapping, Historical sync, Scheduled Sync and Back In Stock.
- **Changed** the Save button to explain via tooltip why it is disabled (missing credentials or invalid field mapping).
- **Changed** the historical sync controls to live in the Historical sync tab instead of the page header.
- **Changed** newsletter subscribers to be identified only after confirming their subscription. Existing `klaviyo_subscriber` cookies are treated as anonymous until the next confirmation. The subscriber marker is only created at confirmation: if it is removed later (the visitor navigates on before giving consent, or declines and later re-accepts), the subscriber stays anonymous until the next confirmation.
- **Changed** the "Klaviyo Cookies" consent description.
- **Changed** the "Export in Klaviyo Format" buttons on the promotion list and detail pages to download the CSV through the authenticated admin API instead of a plain browser navigation. A failed download now shows an error notification.

### Fixed
- **Fixed** historical sync date range excluding records on the last selected day.
- **Fixed** customer and newsletter subscriber data (email, name, address) being rendered into cacheable storefront HTML. The identity is now loaded client-side from a dedicated no-store endpoint (`/account/klaviyo/identity`).
- **Fixed** hardened the promotion code export: it is now an authenticated admin API call that requires the `promotion:read` and `promotion_individual_code:read` privileges. Integrations exporting codes need both privileges from this version on. **Upgrade note:** Shopware caches route annotations per class and does not re-read them in production. If the system cache lives outside `var/cache` (e.g. Redis), run `bin/console cache:pool:clear cache.annotations` before `bin/console cache:clear`, otherwise the old unauthenticated route stays active.
- **Fixed** the identity endpoint answering with a cacheable "anonymous" result when resolving the identity fails; it now returns HTTP 503 so the storefront retries on the next page view.
- **Fixed** the Mapping tab silently dropping stored custom field mappings when the custom fields could not be loaded; the mapping is now left unchanged and an error notification is shown.
### Removed
- **Removed** the Twig blocks `klaviyo_integration_settings_content_sales_channel_customer`, `klaviyo_integration_settings_content_sales_channel_order` and `klaviyo_integration_settings_actions_historical_events_synchronization_control` from the admin settings page template. Their content now lives in the Mapping and Historical sync tabs of `klaviyo-integration-settings-general`; third-party overrides of these blocks must be moved to the tab templates.
- **Removed** the unused admin template `sw-promotion-list-override/sw-promotion-list.html.twig` (targeted the old `sw-promotion-list` component and was never loaded).

## [1.24.0] - 2026-08-26
### Fixed
- **Fixed** Bug in Order Partially Shipped & Partially Paid event
- **Fixed** Prevent automatic sync customers on plugin installation

### Removed
- **Removed** automatic daily subscriber sync

## [1.23.0] - 2026-06-09

### Fixed
- **Fixed** the Back In Stock field visibility and inheritance issues.

### Changed
- **Changed** the API revision to revision `2026-01-15`.

### Removed
- **Removed** cookie consent requirement for the `Started Checkout` event.

## [1.22.0] - 2026-02-27

### Fixed
- **Fixed** PHP 7.4 compatibility

## [1.21.0] - 2026-02-05

### Fixed
- **Fixed** Prevent duplicate products from Abandoned cart mail
- **Fixed** Prevent uncoupling line items after restoring order
- **Fixed** Fix cookie consent handling

## [1.20.0] - 2025-11-27
### Fixed
- **Fixed** a PHP 7.4 compatibility issue.

## [1.19.0] - 2025-10-30

### Added
- **Added** missing customer data properties (e.g., company, title and extra address line) to the customer sync process for **full data integrity**.
- **Added** the plugin version number to all API request headers to **aid debugging and support** on external services.

### Fixed
- **Fixed** a critical bug that caused the creation of **duplicate customer profiles** during data synchronization.
- **Fixed** an issue where product categories were incorrectly sent as a single string; they are now correctly sent as a **list/array** to meet API requirements.

## [1.18.0] - 2025-09-11

### Added
- Add missing cookie consent validation to events

### Fixed
- Fix translation in plugin
- Fix Boolean Customer property not synced
- Fix custom field handling for Order Events
- Fix warning in FullCustomerOrderSyncOperation
- Fix subscription through Back In Stock form
- Fix sales channel configuration validation
- Fix customer address in Order events

## [1.17.0] - 2025-07-10
This release significantly improves efficiency by reducing redundant Klaviyo API calls during sync operations, and it prevents the dispatch of multiple Double Opt-In emails to customers.

### Fixed
- Resolved an issue causing an infinite loop in sync tasks.

## [1.16.0] - 2025-07-01

This release introduces several changes to enhance the functionality and maintainability of the Klaviyo Shopware integration. The most notable updates include the removal of the dependency on `od/sw6-job-scheduler`, the addition of date-based filtering capabilities, and improvements to serializers for handling customer data.

### Added
- Add date-based filtering for historical event tracking synchronization.

### Changed

- Integrate the job scheduler in Klaviyo plugin.
- Replace text field for `Klaviyo List ID` with a select field in the configuration.

### Fixed

- Fix birthday and custom fields for Customer Profile sync.
- Fix onsite script loading issue.
- Fix for invalid email address stuck in the queue.
- Fix Customer Group translation issue.
- Fix abandoned cart restoration issue.
- Improvements for Event Tracking synchronization.
- Fix order date handling in Order Sync.
