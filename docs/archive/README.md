> **Archived (KLAVIYO-278, 2026-11-05).** This README, the two store changelogs next to it and the `doc/` folder are the original plugin documentation. They are outdated and partly incorrect (classes, commands and the test setup they describe no longer exist) and are kept for reference only. The current documentation lives in `docs/` and the plugin root.

# Klaviyo Integration 

This plug-in integrates a new module in Shopware which allows the integration of [Klaviyo](https://www.klaviyo.com/)

The main feature of this plugin is the integration of [Klaviyo Event Tracking](https://help.klaviyo.com/hc/en-us/articles/115005082927-Integrate-a-Custom-Ecommerce-Cart-or-Platform)

The plugin offers the following features:

* Tracking customer data
* Tracking subscribers
* Tracking website activity
* Tracking order activity
* Tracking products

Requirements
---
* Shopware >= 6.7.0.0

Embedded Dependencies:
---
* OD Scheduler ^4.0.0

Documentation
---
* [Installation instruction](./doc/installation.md)
* [Capabilities and restrictions](./doc/capabilities_and_restrictions.md)
* [Plugin Implementation Overview](./doc/plugin_implementation_overview.md)

Testing
---
To perform tests, phpunit.xml.dist must be configured properly (at least KLAVIYO_PRIVATE_KEY const parameter), overwise this tests willl be skipped.
Run the following command to execute common testsuite in module root:
```
./bin/phpunit.sh --testsuite General
```
How to run load tests:
```
./bin/phpunit.sh --testsuite Load
```
