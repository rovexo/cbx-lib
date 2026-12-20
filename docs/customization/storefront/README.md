---
sidebar_position: 1
sidebar_label: Overview
description: "Start here to design a custom CBX storefront, for people and AI design tools such as Claude Design: how to work, the design guide, what decides a screen's variant, the user story flows, and one page per screen with its parts, variants, states, messages, phone layout and settings."
---

# Designing a custom storefront

Everything a designer, or an AI design tool such as Claude Design, needs to design a CBX storefront
without overlooking a detail: every screen a shopper can reach, what it is for, how it changes with
the store's settings and the visitor, what it says in each state, and the rules every screen
follows.

> **For the next CBX 4 release.** This section describes the storefront as it comes with the next
> CBX 4 release: its design, the colour scheme setting and several screens are new there, and on
> CBX 4.0.x the storefront looks different. The pictures were taken in a demo store before the
> release and are replaced by final ones when it is out.

The storefront is white-label. It sits inside the store's own website (Joomla, WordPress or
Magento), and one store can show the same screen in several ways: a guest may see prices where a
sales partner sees "Prices on request"; a store with Commerce has other ways out of the cart than a
classic one. A design that covers only the one way you happen to see will break for the others.

## How to work

1. **Ask what the store is.** The nine questions in the
   [design guide](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
   (Commerce mode, sales partners and direct customers, automatic or manual pricing, visitor, price
   state, net or gross, page layout, platform, colour scheme). Without answers, use the defaults
   and design every variant. Then ask the few questions at the top of the screen's own page.
2. **Know what decides the variant.**
   [Storefront screens and their variants](../../functional/com_configbox_storefront_screens.md)
   explains the five things that change most screens, the finish buttons and the ways out of the
   cart, and names every variant.
3. **Follow the shopper.** The [flows](flows.md) show each user story as a path, one row per
   variant, so you see what comes before and after the screen you design.
4. **Design the screen from its page** (below): its parts, what every control does and where it
   leads, variants, states and messages, phone layout and settings. Each page has the same
   headings, so nothing is skipped. Design the feedback too: busy buttons, dimmed figures while
   they update, inline errors, dialogs and where the focus goes are part of each screen.
5. **Use the design rules.** The [design guide](../com_configbox_storefront_design.md): copy,
   tokens, states, light and dark, icons, component classes, and re-branding in one CSS rule.
6. **Check it** against the guide's
   [checklist](../com_configbox_storefront_design.md#12-checking-a-design).
7. **Hand it to code.** Each page's "Technical details" lists its templates, classes, scripts,
   requests and text keys, and links the guides for
   [templates](../com_configbox_overriding_views_and_templates.md),
   [CSS and JavaScript](../com_configbox_assets_and_amd.md) and
   [texts](../com_configbox_language_overrides.md). Keep the classes and data attributes the
   scripts use, or the screen stops working.

## The screens

| Page | Screens (views) | Stories | Look today |
|---|---|---|---|
| [Product list](product-list.md) | `productlist` | US-1.1, 1.4 | Storefront design |
| [Product page and reviews](product-page.md) | `product`, `reviews`, `reviewform` | US-1.2, 1.3, 8.1, 8.2 | Storefront design |
| [Configurator](configurator.md) | `configuratorpage`, the question types, overview, steps, price bar, advisor | US-2.1 – 2.11 | Storefront design |
| [Cart](cart.md) | `cart`, PunchOut | US-3.1 – 3.5, 6a.9 | Storefront design |
| [Classic checkout](classic-checkout.md) | `checkout` and its steps, `customerform`, `paymentresult` | US-4.1 – 4.8 | Storefront design |
| [Sign-in, classic account and classic quotes](classic-quotes-and-account.md) | `user`, `userorder`, `rfq`, `rfqthankyou`, `saveorder`, `terms`, `loginrequired` | US-5.3 – 5.5, 6.1 – 6.3, 7.1 – 7.6 | Quote request, thank-you, Save cart, address page and registration in storefront design; order page in storefront design; sign-in tokenised; account page older |
| [Checkout & quotes, and the Commerce checkout](checkout-and-quotes.md) | `commerce2exit`, `commerce2checkout`, `commerce2payment`, `commerce2addresses` | US-4, 6.1, 6a.4 | Checkout & quotes and the Commerce checkout and the payment page in storefront design; address book older |
| [Quote and order pages](quote-and-order.md) | `commerce2quote`, `commerce2order` | US-4.9, 5.4, 6.2, 6.4, 6a.4 – 6a.8 | Storefront design |
| [Customer area](customer-area.md) | `commerce2customer` and its tabs, the company request page | US-6a.7, 6a.8, 6a.10 | Storefront design |
| [Sales partner area](partner-area.md) | `commerce2partner` and its tabs, the application page, `invitation` | US-6a.1 – 6a.6 | Storefront design |
| [The webhook reference](webhook-reference.md) | `webhookdocs` (the developer page at `/cbx-api/v1/docs/webhooks`) | - | Own page, light and dark from the reader's system |
| [Pricing, approvals, dealer locator](more-commerce-pages.md) | `quotepricing`, `approvals`, `partnerlocator`, `commerce2unavailable` | US-6a.5, 6a.8 | Storefront design; dealer locator older |

"Older" means the screen does not use the storefront's components and tokens yet, so it does not
follow the colour scheme or a store's re-branding. Design those screens in the storefront's
components, as the design guide describes, rather than copying their current look.

## Every page has

- **At a glance**: the views, where the visitor comes from and goes to, when the screen exists at
  all, and whether it is in the storefront design.
- **Questions for this screen**: what to ask before designing it, with a default for each.
- **What is on it**, in reading order on a wide screen, with the class names of its parts.
- **Interactions**: every control, what happens when it is used (in place, a dialog or a new page),
  the feedback while it works, where the focus and the visitor end up, and what differs on a phone.
- **How it connects**: every way a visitor arrives and every way out, each linked to its screen,
  and the [flows](flows.md) the screen is part of.
- **Variants**, by the short names of the screens and variants page, and when each applies.
- **States and messages**: empty, not found, loading, busy, error and dialogs, with the exact text.
- **Phone and tablet**: what moves, folds or hides, at which width.
- **Data**: what the templates get to show on `$this`, where each value comes from (the model, a
  helper or the view class) and its shape: a generated record class, a data class or plain arrays.
  It is the data a design can rely on, and where a coding agent adds more.
- **Settings that change it**: the exact labels and where they are set.
- **Easy to overlook**, and links to the flows the screen is part of.
- **Technical details**: in the at-a-glance table the templates, the root element and its state
  classes, the stylesheets, the scripts, the requests and the text keys; under "Technical details"
  what does not fit there, such as which template renders which part.

The [customer area](customer-area.md) and the [sales partner area](partner-area.md) are one view with
many tabs; there each tab has its own at-a-glance block (address, who sees it, templates, root
element, scripts, requests, data and texts), so a tab reads like a screen of its own.

The addresses of the Commerce checkout's steps, in every language, are in
[Addresses of the checkout's steps](step-addresses.md).

The wording of every screen is in [Default texts](texts/README.md): each text key with its English and its
longest translation, the languages CBX ships and how long each one gets.

## The same on every screen, technically

- **The wrapper.** Every view renders in `div.cb-content.kenedo-view.view-<view name>`
  (`KenedoView::getViewAttributes()`), plus `page-class-<suffix>` from the menu item, `data-view-id`,
  and `data-init-calls-once` / `data-init-calls-each`, which list the AMD functions that start its
  scripts. Views in the storefront design also carry `cb-scheme-light`, `cb-scheme-dark` or
  `cb-scheme-auto` (`helpers/storefrontscheme.php`).
- **Tokens** live only in `assets/css/storefront.css`, declared with zero specificity (`:where`), so a
  `.cb-content` rule in your `custom.css` overrides them. No server code writes tokens.
- **Stylesheet order**: a namespaced Bootstrap 5.3.8, Font Awesome, `general.css`, the view's own
  stylesheets, then `custom.css` last.
- **Texts**: keys in `language/<tag>/frontend.ini`, overridden in
  `language_overrides/<tag>/overrides.ini`. Many keys carry their English text as a default.
- **After an XHR update** a view is replaced and `cbViewInjected` fires: start your own scripts there
  too, not only on page load.
- **Every template, stylesheet, script and text can be overridden** as the
  [customization guide](../com_configbox_overriding_views_and_templates.md) describes; each page names
  its files so you know which to copy.

## Details that are easy to miss on any screen

- **The price state.** Every price can be shown, on request (a note instead) or hidden (nothing, not
  even a note). Design all three wherever a price appears.
- **Buttons a visitor does not get.** The finish buttons and the cart's exits depend on the visitor
  and the settings; never draw one that the variant does not have, and design the empty case.
- **States, not just the resting screen**: empty lists, not found, loading skeletons, busy buttons
  with their busy label, errors under fields and in dialogs, things that are not available.
- **Light and dark**, at 390px and 1440px, and in the store's longest language.
- **Long content**: product and company names, answers with long titles, many lines, many tabs.
- **Sticky parts**: the configurator's price bar, the cart's phone bar, summary cards that stay in
  view. Host widgets must clear them.
- **Keyboard and screen readers**: focus visible on every control, focus moved where the page moves
  it, live announcements kept.
- **The host website** owns the header, footer and breadcrumb (on Joomla), and on Magento the cart and
  checkout. [What to draw around the storefront](../com_configbox_storefront_design.md#the-website-around-the-storefront)
  in a mockup.

## Not covered here

E-mails and PDF documents ([E-mails](../../technical/com_configbox_emails.md),
[PDF documents](../../technical/com_configbox_pdf_documents.md)) and the back office
([Admin Guide](../../admin-guide/README.md)). How to put a design into templates and CSS:
[Views & templates](../com_configbox_overriding_views_and_templates.md) and
[Assets & JavaScript](../com_configbox_assets_and_amd.md).
