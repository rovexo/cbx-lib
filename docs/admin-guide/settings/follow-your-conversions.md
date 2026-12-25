---
sidebar_position: 12
sidebar_label: Follow your conversions
description: Send every step from the first look to the order to Google Tag Manager and Google Analytics 4, set Google up from the store or by hand, and read the store's own list of events.
---

# Follow your conversions

> **Audience:** store owners and whoever looks after the advertising · **Scope:** the Conversion tracking screen, its settings and the tracking fields of products, product lists and customer groups · **Last reviewed:** 2026-12-24

> **Available from CBX 4.1.0.**

**What this does** — Your store reports what visitors do: a product viewed, a configuration started, something put
into the cart, an order, a quote. Google Tag Manager passes this on to Google Analytics and your advertising
accounts. The store also keeps a list of its own, so you can look up what happened without Google.

Sales partners and direct customers are kept apart in every event, and products are named by a **Tracking ID** that
stays the same when you change a title.

## Switch it on

1. Open **CBX → Settings → Connections and tracking → Conversion tracking** and set **Track conversions** to yes.
2. Enter your **Tag Manager container ID** and your **GA4 Measurement ID**. If you let the store set up Google (below), it
   fills in both.
3. **Who loads Tag Manager**: leave **My website does already** if an extension, your template or your agency added Tag
   Manager. The store then uses what is there. Choose **The store, on its pages** only if nothing loads it yet.
4. Save. Open a product in your store, then **CBX → Conversion tracking**: the event is in the list.

![Settings > Conversion tracking, switched on, with a container ID and a Measurement ID](./img/settings-conversion-tracking.webp)

### Your website has Tag Manager already

Nothing is loaded a second time. Enter the ID of the container your website loads, and in the Google set-up choose the same one.
If the Tag Manager code on your website contains `&l=` with a name, enter that name under **Name of the data layer**.

After the set-up, the tab **Google set-up** shows under **On your website** whether a visitor's page had the container, whether it was
loaded twice, or whether your website loads another one.

## Set up Google

Google Analytics only reports on customer groups, sales partners and quotes once these are registered there, and Tag
Manager needs a tag that passes the events on. The tab **Google set-up** has two ways to get there.

### Let the store do it

The store signs in to Google with a sign-in client that belongs to you. You create it once, in about ten minutes.
Google renames its menus now and then; the words may differ slightly.

1. Open [Google Cloud](https://console.cloud.google.com/) and create a project, for example "Store tracking". If your
   company's organisation in Google asks for a billing account, choose one, or create the project without an organisation.
2. Under **APIs and services → Library**, enable the **Google Analytics Admin API** and the **Tag Manager API**.
3. Open **Google Auth Platform**. Enter a name and your e-mail address. As audience choose **Internal** if you have
   Google Workspace, otherwise **External**.
4. With **External**, click **Publish app** under **Audience**. While the app is in testing, Google ends the connection
   after seven days. If the button is disabled, complete the **Branding** page first.
5. Under **Clients**, create a client of the type **Web application**. As **Authorised redirect URI**, paste the address the
   **Google set-up** tab shows.
6. Copy the client ID and the client secret into the tab and click **Connect with Google**.
7. Google may warn that the app is not verified. It is your own app: open the details and continue. Tick every box
   on the page that follows; the store needs all of them.

The tab lists the same steps with a link to each page at Google.

![The Google set-up tab with the steps at Google, the redirect address and the fields for client ID and client secret](./img/conversion-tracking-google.webp)

Then, in the tab:

1. Choose the **Analytics property** and the **Tag Manager container**, and click **Use these**. You need the right to edit
   the property and to publish the container.
2. Click **Create the missing entries**. Nothing that exists is changed or deleted. Keep the page open; if you leave it, start again
   and it goes on where it stopped.
3. Look at the workspace **ConfigBox** in Tag Manager, then click **Publish the workspace**. Your website changes
   only now.

The tab then shows **Google is set up**. Open a product in your store and look at **Realtime** in Analytics: `view_item`
appears within a minute. **Check again** looks whether everything is still there.

You can disconnect afterwards. What was created stays. If the tab says that your store is **no longer connected to
Google**, your events still arrive; click **Connect again** when you want to check or change something.

### Do it by hand

**In Google Analytics**, under **Admin → Custom definitions**, create these dimensions:

| Name | Scope | Parameter |
|---|---|---|
| Customer group | User | `customer_group` |
| Buyer role | User | `buyer_role` |
| Buyer type | User | `buyer_type` |
| Sold by | Event | `sales_channel` |

Under **Admin → Key events**, add `generate_lead` (a quote was requested) and `quote_accepted`. `purchase` is a key event
already. You need no custom metrics. `quote_request_start` tells you how many people begin a request; it is no key event.

**In Google Tag Manager**, import the file the tab offers under **Download the container file**: **Admin → Import
container**, a **new workspace**, and **Merge**. Enter the GA4 Measurement ID in the store's settings first; the file contains
it. If your container has a Google tag already, delete the imported one, or visits count twice.

To build it yourself instead, you need:

1. Data layer variables for `event_id`, `ga4_sender`, `user_id`, `customer_group`, `buyer_role`, `buyer_type`,
   `sales_channel`, `ecommerce.currency`, `ecommerce.value` and `ecommerce.transaction_id`.
2. A trigger of the type **Custom event** for the store's events, only when `ga4_sender` equals `browser`.
3. A tag **Google Analytics: GA4 event** with the event name `{{Event}}`, **Send ecommerce data** from the data layer, the
   event parameters `event_id`, `sales_channel`, `user_id`, `currency`, `value` and `transaction_id`, and the
   user properties `customer_group`, `buyer_role` and `buyer_type`. Tag Manager adds e-commerce data by itself only to
   events Google knows: without the last three parameters, quotes arrive without an amount.

Check it in Tag Manager's **Preview**: open a product in your store, and `view_item` must appear. Then publish.

New dimensions fill from the day you create them. Google can take a day or two until reports show them.

## Name products for your advertising accounts

Every product and product list has a group **Conversion tracking**. The **Tracking ID** and the **Tracking name** are
filled in once and stay when you rename the product.

- Use the same Tracking ID as the item ID in your product feeds at Meta, Pinterest and Google Merchant Center.
  That is how they know which product was bought.
- **LinkedIn** knows conversions, not products: enter the ID of the LinkedIn conversion that belongs to the product.
- Change a Tracking ID only if you must. Reports treat the product as a new one from then on.

## Read the events

**CBX → Conversion tracking** lists what happened in the last 30 days, newest first. Choose another **Period**, or search for
an order number, a quote number or a Tracking ID. **More filters** narrows the list down by event, product, person, customer
group and who sold it. Click a column's title to sort by it, again to turn the order round. Click an event to see everything
that was recorded, with links to the product in the back office and in the store.

The table above the list compares sales partners with direct customers, from the first look to the order. Click a number to
see its events. It follows the period, not the other filters.

![The Conversion tracking screen: sales partners and direct customers compared, and the list of events below](./img/conversion-tracking-events.webp)

- **No consent** — the visitor did not agree to statistics. The event is counted, without the person.
- **Google** — this column shows only if your store's server reports to Google. **Waiting** events go out with
  the next run of the [recurring scripts](../getting-started/schedule-the-recurring-scripts.md). For a **failed** one, open
  it to see why and click **Send again**. Google accepts events up to 72 hours old; a notice above the list tells you until when.
- **Sent** means Google received it. Google does not say whether it understood; check that in Analytics under
  **Admin → DebugView**.

Events are deleted after the number of days in the settings (180 at first).

## Good to know

- **Consent** — the store passes your cookie banner's answer on to Google (consent mode). Your tags decide what they do
  with it.
- **Orders without online payment** count when they are placed, or when you mark them as paid: your choice in the
  settings.
- **Prices of sales partners** are not sent while they look around. Their orders carry the amount.
- **On Magento**, cart, checkout and orders are Magento's own. Your store reports here what happens in the configurator: a
  product viewed, a configuration started, a quote. Use Magento's own Google settings or your extension for carts and purchases.

## Related

- [Your store and the GDPR](data-protection-gdpr.md)
- [Tour the Settings sections](tour-the-settings-sections.md)
