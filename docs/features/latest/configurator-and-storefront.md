---
sidebar_label: "Configurator & storefront"
sidebar_position: 2
description: "What's new for shoppers — an AI advisor beside the configurator, a reactive client state, headless configuration, and the address and checkout fixes that stop orders being lost."
---

# Latest features: the configurator and the storefront

**What a shopper meets has changed the most.** The configurator kept its shape — pages, questions,
answers, a live price — and gained a conversation partner, an honest client state, a headless twin, and
a set of small corrections in the places where a store actually loses an order: the address step, the
delivery selection, the moment a select claims a value nobody chose.

← [Back to Latest features](README.md)

## At a glance

**Value:** A storefront that helps people choose, shows the right price to the right customer, and
does not lose an order on the way to checkout.

**For:** end customer · B2B buyer · merchant · developer (headless storefronts).

**Problem it solves:** Configurable products lose buyers in three places — when they cannot decide,
when the price they see is not theirs, and when the checkout trips over an address. A storefront also
has to be reachable by things that are not browsers: apps, tests and AI assistants.

**Key benefits:**
- An AI advisor beside the configurator that explains, compares and makes the selections for the
  visitor.
- Product pages with a media gallery (pictures, videos, YouTube, embedded pages).
- An image or a 3D model of exactly what the customer configures, drawn by a program of the store's own (from CBX 4.1.0).
- The configurator can be reserved for signed-in customers, on every host.
- Every price follows the customer's group: net or gross, hidden, or "on request".
- Everything the page does can be done headlessly, through the same API.

**Proof points:**
- **Twelve question types** ship, and a custom type can describe itself so the advisor and any API
  client can operate it. → [Question types the AI understands](../../customization/com_configbox_question_types_and_ai.md)
- **One runtime API serves the page, the advisor and headless clients** — no HTML parsing needed.
  → [The runtime API](../../technical/com_configbox_runtime_api.md)
- **The guest gate refuses with a proper 403** on every configurator task and on add-to-cart, not just
  by hiding a button. → [Customer identity](../../technical/com_configbox_customer_identity.md)
- **Text a customer types is shown as text** on pages, in mails and in PDFs; the PDF renderer runs no
  PHP or JavaScript. → [PDF documents](../../technical/com_configbox_pdf_documents.md)
- **Views announce when they are ready** (`view-init-done`), which makes the storefront reliable to
  automate and test.

**What sets it apart:**
- The advisor acts through the same API as the page, so it can do nothing the visitor could not.
- A configurable product with a price of 0 never reads as free: it shows "from € …" or "Price on
  request".
- The address step keeps an explicit "please choose" through every country → state → county
  rebuild, so no address is filled in by accident.

**Platforms:** Joomla: built and tested · WordPress: ships, partly verified (site search uses
WordPress's own search) · Magento 2: the configurator ships; Magento owns the product page gallery,
cart and checkout.

**Visuals:**
- [The configurator on the storefront](../../admin-guide/products/img/storefront-configurator.webp)
- [A product page with its media gallery](../../admin-guide/products/img/storefront-product-gallery.webp)
- [A YouTube video in the gallery, loaded on click](../../admin-guide/products/img/storefront-gallery-youtube.webp)
- [Search results that found a product by an option](img/site-search-results.webp)

---

## Each configuration drawn as it is, in 3D too

Stacked images show a colour well and a width badly. With the visualization **Generated image** (from CBX 4.1.0) CBX hands
the selections to a program and shows the image it sends back, or a **3D model** the customer turns with the mouse or a finger.
The program is anything that answers an HTTP request: a render farm, a CAD system, a script. A few lines of PHP in the store's
customization folder do as well, without another server.

One program can serve all products, or each product has its own. Images are kept, so the same configuration is drawn once.
When the program is down the product image shows and the sale goes on. The same shapes work the other way round: a store's
renderer answers other programs at `POST /cbx-api/v1/visualizations/{renderer}`.

- [Show generated images and 3D models](../../admin-guide/products/show-generated-images.md) ·
  [the image endpoint, for developers](../../technical/com_configbox_visualization_endpoint.md) ·
  [renderers inside CBX](../../customization/com_configbox_visualization_renderers.md)

## An assistant sits beside the configurator

A visitor configuring a product gets a floating chat panel. It knows the product — structure, answers,
prices, descriptions, detail panes — talks in the visitor's language, and **acts**: it makes
selections, explains why an option is unavailable, runs what-ifs, scrolls the page to the question it
is talking about, and puts the finished configuration in the cart.

The design decision that makes it safe is worth stating: the assistant is a **second client of the same
runtime API the page itself uses**, executed in the visitor's own request and session. There is one
configuration state, one validation path, one refresh mechanism — so the assistant can never do
anything the visitor could not do themselves, and there is no admin surface behind any of its tools.

- [The configurator chat advisor, in full](../../technical/com_configbox_chat_advisor.md#1-the-concept--one-state-two-clients) ·
  [the feature summary](ai-assistant.md)
- [Admin Guide: set up the assistant](../../admin-guide/ai-assistant/set-up-the-assistant.md)

## The configurator can be for signed-in customers only

A B2B store, a dealer portal, a brand that quotes only to account holders: they want the
configurator behind a login, and until now that meant hiding a button and hoping. One setting —
*Configurator for signed-in customers only* — now closes every way in at once: the product page
shows a sign-in note where the configurator would be, the injected fragment and every
configurator task refuse a guest with a proper 403, and so does the add-to-cart. Staff in the admin
area and a token bound to a customer are never affected.

What made it possible is that ConfigBox now **knows who the host's signed-in customer is on every
host**, not just Joomla. ConfigBox keeps its own customer records; the link to the host's user used
to be filled by Joomla's user plugin alone, so on Magento a signed-in customer configured as an
anonymous guest. The session is now bound to the customer on every storefront request — created
on first sight, name and e-mail copied, a guest's carts carried into the account, and detached
again after a logout.

- [Customer identity — the binding and the gate](../../technical/com_configbox_customer_identity.md)

## Products are found by the site's own search

On Joomla, the site's search box finds products — by title, SKU, description and by the names of
their options, per language — next to the site's articles, and the index follows the catalog by
itself. → [Site search](site-search.md)

## Pages for partners and for companies

With Commerce and sales partners switched on, the storefront has a **Become a partner** page, where
a visitor creates an account and asks for a sales partner account in one step, and a **partner area**
where an approved partner's employees keep their customers, quotes, orders and earnings. Companies
that buy for themselves get a **company account** page for their members, roles and order limits.
→ [Sales partners](sales-partners.md) · [companies and B2B accounts](b2b-companies.md)

## Product pages, cards and who is signed in

- A product page can carry a **media gallery**: a slideshow of pictures, videos, YouTube videos and
  embedded pages after the product's own picture, keyboard and swipe included, YouTube loaded only on
  a click. → [Admin Guide: add a media gallery](../../admin-guide/products/product-media-gallery.md) ·
  [how it works](../../technical/com_configbox_product_media.md)
- A configurable product whose own price is 0 no longer reads as free: its card says **from € …**
  (what the starting configuration costs) or **Price on request**, and agents and search engines get
  the same figure. → [Admin Guide: add a product](../../admin-guide/products/add-a-product.md#good-to-know)
- The partner area, the customer area and the account page say **who is signed in**, with **Log
  out**, which lands on the shop's home page. Address forms there use the shop's own country, state,
  county and city lists. → [Admin Guide: companies that buy for themselves](../../admin-guide/commerce/companies-that-buy-for-themselves.md#the-customer-area)
- Text a customer types is shown as text on the store's own pages, in its mails and in its PDFs,
  and the PDF renderer no longer runs PHP or JavaScript found in a document; the page header and
  footer are drawn by code instead. → [PDF documents](../../technical/com_configbox_pdf_documents.md)

## The client state became a store

The configurator page's client state used to be a write-once jQuery blob on `#configurator-data` that
drifted out of sync with the server the moment anything interacted. It is now a small **Redux-style
store** — a single immutable state tree with `dispatch` / `getState` / `subscribe`, normalised
questions by id, a per-question selection map, and one action that folds each server response in
atomically. The classic accessors still work as thin shims over it, so existing customizations are
unaffected.

- [The store, and the accessors that now shim it](../../migration-to-cb4/whats-new-for-devs.md)
- [The configurator loop, client and server](../../technical/com_configbox_configurator_questions.md)

## Live figures in the configurator

> **Available from CBX 4.1**, the next minor release. CBX 4.0.x does not have it.

A question can now show instead of ask: a text of the store's own with calculated values in it - the volume, the area to
paint, the current weight - each with its unit, updated with every choice. It never blocks the cart and stays out of
the overview and the order.

- [Show calculated values](../../admin-guide/products/show-calculated-values.md)
- [Live figures in a question type of your own](../../customization/com_configbox_custom_question_types.md#210-a-type-that-shows-live-figures-or-takes-no-answer)

## Questions that can describe themselves

CBX ships thirteen question types (twelve on 4.0.x). What is new is that a **custom** type no longer has to be a black box
to everything except its own template: a type can now state what a selection means, what it accepts,
and what SKU it stands for — which is what lets the chat advisor, the runtime API and any headless
client operate it as fluently as a stock type instead of guessing at its payload shape.

- [Question types the AI understands and controls](../../customization/com_configbox_question_types_and_ai.md)
- [Adding a question type](../../customization/com_configbox_custom_question_types.md) — including
  `getSku($selection)`, the override that makes a type *ordered* rather than merely configured, so the
  order line freezes the part number the selection stands for

## A product can be configured without a browser

Everything the configurator page does is reachable with an HTTP client and a cookie jar: fetch the
configuration, set a selection, preview one without committing it, ask why a question is unavailable,
add the result to the cart. Nothing needs HTML parsing. This is what the assistant runs on, and it is
equally the surface for a headless storefront, a mobile app or an integration test.

- [The runtime API — configuring a product without a browser](../../technical/com_configbox_runtime_api.md)
- [The response envelope both surfaces share](../../technical/com_configbox_api_contract.md)

## The address step tells the truth

The country → state → county pickers rebuild each other as the visitor chooses. That rebuild used to
drop the "please choose" placeholder, which silently made whichever state sorted first the select's
value while the widget on screen displayed something else — a wrong address that looked like a chosen
one. The cascade now keeps an explicit placeholder with its localized label through every rebuild.

- [The cascading geography selects](../../technical/property-types/geography-selects.md)
- [Customer fields and how they are tailored](../../admin-guide/settings/tailor-the-customer-fields.md)

## Checkout, all the way to the thank-you page

The classic checkout takes money through the [payment subsystem](payments-and-commerce.md): a ledger,
an explicit state machine, and settlement by return, webhook or poll. The journey through to the
thank-you page — including what a customer sees while a payment is still pending — is covered end to
end.

- [Payments: states, settlement and the post-payment journey](../../technical/com_configbox_payments.md)
- [Admin Guide: track payments](../../admin-guide/orders/track-payments.md)

## Prices only where they belong

Whether a visitor sees prices at all is a **customer-group** policy, not a template choice — a B2B
group can be set to request a quote instead of seeing figures. That policy holds on every surface,
including the headless ones.

- [Where prices come from](../../admin-guide/pricing/where-prices-come-from.md)
- [Customer groups: the B2B policy hub](../../functional/com_configbox_commerce_setup.md) ·
  [Admin Guide](../../admin-guide/commerce/set-up-customer-groups.md)

## Quotes, saved carts, and editing a configuration again

A configuration is a first-class object, not a form submission: it can be saved, reopened from the cart
and re-edited, quoted rather than ordered, and it freezes into the order exactly as configured.

- [Quotations and saved carts](../../admin-guide/orders/quotations-and-saved-carts.md)
- [What end-customers can do, as user stories](../../functional/com_configbox_user_stories.md)
- [Editing a product from the storefront](../../admin-guide/products/edit-from-the-storefront.md)

## A view that says when it is ready

Small, but it removes a whole family of intermittent failures from anyone automating the storefront or
the admin. Every CBX view now marks itself `view-init-done` (and fires `cbViewInitialized`) at the
point its handlers actually exist — not when the markup appeared. The old marker was called
`view-processed`, a name that invited exactly the wrong reading, and was renamed on 2026-08-16.

- [View attributes and the readiness markers](../../technical/com_configbox_kenedo_view.md#51-the-wrapper-carries-the-manifest--getviewattributes-906)
- [The AMD loader and how views initialize](../../customization/com_configbox_assets_and_amd.md)

## Images in any rich-text field

Drag, paste or pick a photo in any CBX rich-text editor and it is stored, downscaled and converted to
WebP for you. The [Features track's own bullet](../README.md#smaller-things-that-make-the-admins-day-easier)
describes what happens to the file; the implementation is in
[Editor image upload](../../technical/com_configbox_editor_image_upload.md).

---

*Next: [the admin](admin-experience.md) · [the HTTP API](http-api.md) ·
[back to Latest features](README.md)*
