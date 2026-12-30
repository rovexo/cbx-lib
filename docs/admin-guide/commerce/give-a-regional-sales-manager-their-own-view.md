---
sidebar_position: 11
sidebar_label: A regional sales manager's own view
description: Let a regional sales manager sign in to the back office and see only the sales partners they look after.
---

# Give a regional sales manager their own view

> **Audience:** store admins · **Scope:** Commerce › Regional sales managers, the field **Back-office user**, and what the manager sees after signing in · **Platform:** Joomla, WordPress and Magento · **Last reviewed:** 2026-12-27

> **Add-on:** Regional sales managers are part of the add-on **Sales partner portal**. Without it their screens are hidden and their data is kept. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

**What this does** — A regional sales manager looks after some of your sales partners. Link the
manager's record to the user they sign in with, and the back office narrows itself for them: they
see their own sales partners, those partners' customers, quotes, orders and account requests — and
none of your settings, your catalog or anybody else's partners.

**Before you start**

- Sales partners are in use and the manager has a record under **Commerce › Regional sales
  managers** ([Work with sales partners](work-with-sales-partners.md)).
- You are signed in as a Super User.

## Steps

1. **Give the person the role.** Open **Permissions**, click **Give somebody access**, enter name and
   e-mail address and choose the role **Regional sales managers**. Somebody who has an account already
   gets the role at once. See [Decide who may do what](../settings/decide-who-may-do-what.md).

   The role narrows them from the first sign-in: they see no sales partner until step 2 is done. Their
   page under **Permissions > People** says what else they need and puts it in place.

2. **Link the user.** Open **Commerce › Regional sales managers**, open the manager, choose their
   user under **Back-office user** and save. A user can be linked to one manager. **Does not sign
   in** leaves the manager a contact person only.

   ![The manager's record with the back-office user chosen](./img/regional-manager-user.webp)

3. **Assign the sales partners.** A manager sees the companies that name them as **Regional sales
   manager** (on each company's record, under Status).

## What the manager sees

After signing in they land on **My sales partners**: their figures at a glance, the **Commerce** panel
of the dashboard for their partners' quotes and orders only (status tiles, the trend and the latest
quotes and orders), their partners with territories and figures, the account requests waiting from
their territories and the quotes waiting for prices.

![My sales partners](./img/regional-manager-home.webp)

Their menu holds **My sales partners**, **Commerce** (Quotes, Orders, Companies, Account requests,
Sales territories, All customers) and **Help**. Every list shows their partners' records only, and
the map draws their partners' territories with their figures.

They can keep their partners' company records, territories and commission, decide account requests
from their territories, set prices on quotes that wait for them, and work on quotes and orders.

They cannot add or delete a company, change who looks after a company, mark an order as paid, or
open the settings, the other managers, the catalog or any other part of ConfigBox. An address that
leads to somebody else's record answers "This record was not found among your sales partners."

## Decide what managers may change

Open **Permissions > Roles > Regional sales managers**. The role's areas and rights say what managers
work on: **Approve accounts** lets them decide account requests of their partners, **Price quotes** lets
them price their partners' quotes - release, return for changes or decline - in the back office and on
the website's **Quotes** page, see
[Price quotes by hand](../orders/quotations-and-saved-carts.md#price-quotes-by-hand-manual-pricing).

Under **What they may change on a sales partner**, each box is one thing a manager can do for their own
sales partners:

| Box | Unticked means |
|---|---|
| Change a sales partner's commission | The commission on the company record and per product shows as text |
| Change a sales partner's share of the overage | The same for the share of the overage |
| Change a sales partner's prices and conditions | Customer group, pricing (automatic or manual), may place orders and naming customers show as text |
| Suspend a sales partner and set it active again | The status shows as text |
| Assign sales territories | Territories show as text, on the record and on the map |
| Invite people to a sales partner's account | No **Invite** buttons; invitations already sent stay visible |
| Reset the second sign-in step of a sales partner's people | Only the administration resets it |

All are ticked until you untick them, except the last one. A locked field carries the line "Only the
administration of your store can change this." The boxes do not limit administrators.

**The rest stays closed.** Whatever other roles a manager has, they work for their own sales partners
only and never open the settings or the catalogue.

**Account requests.** A manager sees the requests for their partners' companies, and requests that
name no company yet when the country given is one where one of their partners has a territory. A
request without a country is seen by administrators only.

## Good to know

- **Super Users are never narrowed.** A Super User who is linked to a manager's record gets the
  button **My sales partners** on the companies list, which filters the list to their companies.
- **An ordinary administrator** (one without the role **Regional sales managers**) is narrowed for as
  long as they are linked to a manager, and sees everything again once the link is removed.
- **Removing the link** from a user with the role **Regional sales managers** takes their partners
  away; it does not open the rest of the back office to them.
- A manager has no assistant and no keys of their own.

## Related

- [Work with sales partners](work-with-sales-partners.md)
- Technical: [the regional sales manager scope](../../technical/com_configbox_regional_manager_scope.md),
  [back-office permissions](../../technical/com_configbox_permissions.md)
