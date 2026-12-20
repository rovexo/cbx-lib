---
sidebar_position: 9
sidebar_label: Set up the dealer locator
description: A public page where visitors find your sales partners near them on a map and write to them.
---

# Set up the dealer locator

> **Audience:** store admins · **Scope:** the **Dealer locator** part of **Settings › Sales partners**, the
> **Dealer locator** group of a sales partner's company record, and the storefront page · **Last reviewed:** 2026-12-16

> **Add-on:** the dealer locator belongs to the add-on **Sales partner portal**, like everything about
> sales partners. See [Work with sales partners](./work-with-sales-partners.md).

**What this does** — The dealer locator is a page of your shop where visitors find the sales partners
near them: they choose their country and type their postal code, or let the browser tell where they
are, and get the partners sorted by distance, on a map and in a list. Each partner has its details -
logo, address with directions, phone, website - and a **Send a message** button: the message goes by
e-mail to that partner's team, and they answer the visitor directly.

## Switch it on

1. Open **Settings** and unfold **Sales partners** (sales partners have to be switched on).
2. Under **Dealer locator**, set **Show the dealer locator** to **Yes**, choose the settings below and
   press **Save**.

Switching it on adds a **Find a dealer** entry to the main menu of every language of your shop. If
your menus are arranged differently, move or rename the entry as you like; the setup checklist on the
dashboard names a language whose menu lacks one. While the locator is switched off, the page does not
exist: every address of it - with a menu item or without, also the plain
`index.php?option=com_configbox&view=partnerlocator` - answers "not found". Switching it off hides the
menu entries the shop made for it and switching it on shows them again (on Joomla the entries are
unpublished; on WordPress they stay in the navigation and are left out when the menu is drawn); an entry
you made yourself you remove or hide yourself.

| Setting | What you decide |
|---|---|
| **Map** | **Built-in map** - a world map your shop draws itself, with the borders of countries and states; it needs nothing and sends nothing to anybody. **Google Maps** - streets and places, satellite view; needs an API key, and Google receives the visitor's IP address when the map loads (mention it in your privacy notice). |
| **Google Maps API key** | Only for Google Maps. Create it in the Google Cloud console with the **Maps JavaScript API** enabled, and restrict it to your website's address (HTTP referrers). Without a valid key the page falls back to the built-in map. |
| **Find places with** | Turns addresses and postal codes into points on the map. **OpenStreetMap** (free, the default), **Google** (uses the API key above; the key then also needs the **Geocoding API**) or **None** (you enter every partner's coordinates yourself, and searching by postal code sorts by the most similar postal codes instead of by distance). Lookups are made by your shop's server - the visitor's address never reaches the service - and the answers are kept for half a year. |
| **Contact form** | Whether visitors can write to a partner from the page. |

## Which partners are shown

A sales partner appears when its company is **approved** (not suspended) and **Show on the dealer
locator** is on in the **Dealer locator** group of its company record - it is on for every partner
unless you switch it off.

The group also holds:

- **Logo** - PNG, JPG, WebP or GIF, up to 4 MB. Your shop keeps the original and makes a copy for the
  page that fits into 480 × 240 pixels without being cropped or enlarged, so a wide logo and a square
  one both look right. A logo with a transparent background looks best.
- **Latitude / Longitude** - where the partner's pin goes. Leave them empty: when the record is saved,
  they are looked up from the company's address (street, postal code, city, country), and looked up
  again when the address changes. Enter them yourself when the lookup places the pin wrong - coordinates
  entered by hand are never replaced. Clear both fields to have them looked up again.

The address, phone and website shown are the company's own (the **Company** group of the record).
Partners whose territories cover other countries are found there too: searching Germany lists the
German partners and then those who "sell in Germany".

## Who receives the messages

A message goes to **every employee of the partner who is not suspended** and has an e-mail address -
one e-mail each, sent from your shop's sales address, with the visitor's name, e-mail, phone, postal code
and message, and the visitor's e-mail address to reply to. A partner without employees gets it at the
company's e-mail address; a partner with neither has no **Send a message** button.

Against misuse: the form has a field only bots fill in (they are told the message was sent, and
nothing is sent), and one visitor can send 5 messages an hour (`locator_contact`, see the rate limits).

## Many partners at once

After an import, look up all missing coordinates in one go from the command line:

```bash
php cli/joomla.php configbox:locator:geocode
```

See the [CLI reference](../../technical/com_configbox_cli_commands.md).

## The AI assistant and purchasing agents

While the locator is on, the shop's AI assistant answers questions like "is there a dealer near
Linz?": it finds the partners nearest to a country, postal code or city, gives their address, phone,
website and the link to their details, and - once the visitor has given name, e-mail and message and
confirmed - passes the message on (tools `find_dealers`, `get_dealer`, `contact_dealer`). Customers'
own AI agents get the same over the storefront MCP server (`cbx_shop_find_dealers`,
`cbx_shop_get_dealer`, and `cbx_shop_contact_dealer` for an agent signed in for a customer). The same
rules apply as on the page - listed partners only, no employee addresses given out, the same rate
limit - and the partner's e-mail says when a message came through the assistant or an agent. Details:
[the AI advisor](../../technical/com_configbox_chat_advisor.md) and
[the storefront MCP server](../../technical/com_configbox_storefront_mcp.md).

## For your web agency: conversion tracking

Everything on the page has stable ids and classes, and the page announces what the visitor does, so a
tag manager can count searches, opened partners and sent messages without changes to the shop.

**Elements**

| Id / class | What it is |
|---|---|
| `#cb-dealer-locator` / `.cb-dealer-locator` | the whole locator |
| `#cb-dealer-search-form`, `#cb-dealer-search-submit`, `#cb-dealer-search-locate` | the search, its button, "Use my location" |
| `#cb-dealer-list` | the list of partners |
| `#cb-dealer-contact-open-<partner id>` / `.cb-dealer-contact-open` | a partner's **Send a message** button |
| `#cb-dealer-contact-modal` | the dialog |
| `#cb-dealer-contact-form` / `.cb-dealer-contact-form` (form name `cb-dealer-contact`) | the contact form; gets the class `is-sent` once the message went out |
| `#cb-dealer-contact-submit` / `.cb-dealer-contact-submit` | the form's send button |
| `#cb-dealer-contact-success` / `.cb-dealer-contact-success` | the thank-you message, shown after sending |

Buttons and links also carry `data-cb-track`: `dealer-search`, `dealer-use-location`, `dealer-open`,
`dealer-contact-open`, `dealer-contact-submit`, `dealer-contact-cancel`.

**Events** — each step is a DOM event `cbx:dealer-locator:<step>` that bubbles to `document`, with the
details in `event.detail`; where Google Tag Manager's `dataLayer` is on the page, the same step is also
pushed as `event: 'cb_dealer_<step>'` with the details as fields.

| Step (`cbx:dealer-locator:…`) | dataLayer event | Details |
|---|---|---|
| `search` | `cb_dealer_search` | `country`, `withPostalCode`, `placeFound` |
| `use-location` | `cb_dealer_use_location` | `country` |
| `open` | `cb_dealer_open` | `partnerId`, `partnerName`, `partnerCountry` |
| `contact-open` | `cb_dealer_contact_open` | `partnerId`, `partnerName`, `partnerCountry` |
| `contact-sent` | `cb_dealer_contact_sent` | `partnerId`, `partnerName`, `partnerCountry` - **the conversion** |
| `contact-failed` | `cb_dealer_contact_failed` | `status` (HTTP status, 0 = no answer) and the partner fields |

Nothing the visitor typed - name, e-mail, message, postal code - is passed on. Count conversions on
`contact-sent` (or on the element `#cb-dealer-contact-success` becoming visible), not on the button
press: a press can fail validation.

```js
document.addEventListener('cbx:dealer-locator:contact-sent', (event) => {
	// e.g. gtag('event', 'generate_lead', { dealer: event.detail.partnerName });
});
```

## Good to know

- The page's look follows your template's primary colour; set `--cb-locator-accent` in your own CSS for
  another one.
- A partner's details have an address of their own - `…/find-a-dealer.html#dealer-<id>` - for links in
  e-mails or on social media.
- On phones the map is above the list, and the message dialog fills the screen.
