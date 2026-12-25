---
sidebar_position: 7
sidebar_label: Set the time zones
description: Which time zone dates and times are shown in - for customers, guests and your staff - and how to set it.
---

# Set the time zones

> **Audience:** store admins · **Scope:** the Time zones section, the country and state time zones, a customer's own time zone · **Last reviewed:** 2026-12-13

**What this does** — Every date and time in the store - when a quote was made, when an approval
was requested, when an order was paid - is shown in the time zone of the person reading it. A
customer in New York sees New York time, a colleague in Vienna sees Vienna time, both looking at
the same quote. You only set the fallbacks; most people never have to choose anything.

## Which time zone a person sees

The store goes down this list and takes the first answer it has:

| Who reads | 1st | 2nd | 3rd | Last |
|---|---|---|---|---|
| **A signed-in customer** | the time zone in their account | the time zone of their billing address (state, then country) | their browser's | the store's default |
| **A guest** | their browser's | | | the store's default |
| **Your staff in the back office** | the time zone in their site account | their browser's | | the store's default |

**E-mails** use the recipient's time zone (without the browser, which a mail does not have) and
name the zone after the time, for example *2026-03-03 22:30 EST*. **PDF documents** such as a
quotation use the customer's time zone and name it too.

The browser's time zone is picked up on the first store page a person opens, so a guest never
sees the server's time.

## Set the store's default time zone

1. Open **Settings** and the section **Time zones**.
2. Choose the **Default time zone**. Type a city to find it quickly.
3. Press **Save**.

Leave it on **Same as the website** to use the time zone of the website itself (on Joomla, the
*Website Time Zone* of the Global Configuration).

![The Time zones section of the Settings](./img/time-zones-settings.webp)

## Countries and states with several time zones

A country with **one** time zone needs nothing: leave **Time zone** on *Automatic* and the store
uses that zone. For countries that span several zones, the store already knows the zone of each
state of the **United States, Canada, Australia, Brazil, Mexico and Russia**, and has filled it in
on those states.

1. Open **Settings**, section **Countries and regions**, and the country or state.
2. Choose its **Time zone**, or leave it on *Automatic*.
3. Press **Save**.

A state's time zone wins over its country's. A country with several zones and no state in the
address (and no zone set on the country) falls through to the browser or the store's default.

![A state with its time zone](./img/time-zones-state.webp)

## Where customers choose their own

Customers choose a **Time zone** when they register, when they request a company account and when
they apply as a sales partner or accept an invitation - preselected with their browser's, so most
leave it as it is. Later they change it in the customer area under **Addresses** (or the partner
area under **Company**), in the card **Your time zone**; *Decided by my address* hands it back to
the address. On the checkout and account forms the field shows when **Customer Fields** shows it.

You can also set it on the customer in the back office (**Customers**, field **Time zone**).

## Good to know

- **Times are stored in one zone (UTC) and only converted for showing**, so changing a time zone
  never changes the data, only how it is displayed.
- What other software receives - the API, webhooks, the AI assistants' tools - stays in UTC.
- Your staff's own time zone is the one in their site account (Joomla: *Users* → the user →
  *Basic Settings* → *Time Zone*).
