# Product feed

The plugin ships a Klaviyo XML feed as a Shopware **product export template**; there is no custom feed endpoint.

Product exports in Shopware are sales channels of the type *Product comparison*, so the feed is set up as its own sales channel next to the storefront:

1. In the administration sidebar, under *Sales Channels*, click the **+** (*Add Sales Channel*) and choose **Product comparison**.
2. The first field of the new channel is *Template*. Choose **Klaviyo (XML)** and confirm the "Use template" dialog. This fills in the XML file format, the file name `klaviyo.xml` and the header, product and footer rows (visible on the *Template* tab once the channel is saved). File names must be unique across exports, so change it if you run more than one feed.
3. Name the channel, pick the storefront sales channel whose products, domain, currency and language the feed should use, and choose the dynamic product group that decides which products are exported.
4. Set the interval, switch *Generate via scheduler* on (it is off by default), set the channel to *Active* in the *Status* card at the bottom (also off by default), and save.
5. Reopen the channel: the *API access* card now shows the *Export URL*. Add that URL in Klaviyo as a custom catalog feed. The same card shows a `product-export:generate` console command for generating the file by hand.

The feed sales channel needs no Klaviyo API keys and does not appear in the plugin's own settings page, which only lists storefront and API sales channels.

The template exports one `<Product>` per exported product with the product number as id, title, link, description, price, cover image, categories, inventory policy and stock quantity. Which products and variants are included is decided by the export's own product stream. Adjust the body template in the export if your catalog needs extra fields; it is ordinary Twig like any Shopware product export.
