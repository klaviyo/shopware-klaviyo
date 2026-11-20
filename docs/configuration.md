# Configuration

Open *Settings > Extensions > Klaviyo*. Every setting can be set globally or overridden per sales channel with the sales channel switcher at the top. The Save button stays disabled until both API keys are filled in and the custom field mappings are valid; its tooltip says which of the two is missing.

## Tabs

| Tab | What you set there |
|---|---|
| **Credentials** | Enable the account for the sales channel, public and private Klaviyo API key, and the Klaviyo list used for subscriber sync. Keys are validated against Klaviyo when you save. |
| **Cookie consent** | How the storefront script waits for consent: no consent handling, Shopware's cookie consent manager, or Cookiebot. With Shopware consent the plugin adds a "Klaviyo Cookies" group to the cookie banner. |
| **Tracking** | One switch per tracked event (see [events](events.md)) and tracking of orders from deleted accounts. |
| **Mapping** | The product and order identification fields sent to Klaviyo (product number or id, order number or id), and the custom field mapping for customers and orders: Shopware custom fields that are sent along as Klaviyo profile or event properties. |
| **Historical sync** | Start a one-off sync of the order history or of the subscribers, each optionally limited to a date range, with switches to also include customers without orders or without a subscription. See [background jobs](background-jobs.md). |
| **Scheduled Sync** | Switches for the periodic jobs: the daily excluded subscribers sync and the cleanup of old jobs. |
| **Back In Stock** | Enable the Back in Stock subscription form on product pages and style its pop-up. Individual products can opt out with the "Disable Back in Stock email notifications" switch on the product. |

## Notes

- Changes to the plugin configuration restart the message queue workers, so a running worker picks up new keys without a manual restart.
- Configuration is read from `system_config` under the prefix `klavi_overd.config.*`; a per sales channel value overrides the global one.
- The storefront cookies set by the plugin are `od-klaviyo-track-allow` (the visitor's Klaviyo consent, 30 days), `klaviyo_subscriber` (the newsletter recipient id, set once on double opt-in confirmation) and `klaviyo_identified` (a signed marker telling the storefront an identity can be loaded, see [events](events.md#identification)). With consent handling enabled the latter two are only set after Klaviyo cookie consent. Klaviyo's own script sets `__kla_id` once it is loaded.
