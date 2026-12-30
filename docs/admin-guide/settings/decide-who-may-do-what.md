---
sidebar_position: 4
sidebar_label: Decide who may do what
description: Give your staff roles for the catalogue, quotes, orders and the rest, invite new people, and choose who handles which requests.
---

# Decide who may do what

> **Audience:** store admins · **Scope:** the Permissions screen · **Last reviewed:** 2026-12-27

**What this does** — Everybody who works in CBX has one or more **roles**. A role says which parts of the store a person
sees and which they may change. Somebody with several roles may do what all of them allow together. The screen
**Permissions** in the CBX menu has three parts: **Roles**, **People** and **Who handles what**.

**Who may open it** — Everybody who may open CBX can look at it. Changing roles and people needs the right to do that on
your website, usually a full administrator.

## The areas

Each area has three steps. **None** hides it completely, **View** opens it for reading, **Manage** also changes and deletes.

| Area | What is in it |
|---|---|
| **Catalogue** | Products, pages, questions, answers, rules, calculations, product lists and product texts. |
| **Materials** | Parts, part sources, kits and materials lists. |
| **Quotes** | Quotes and the deals on them. |
| **Orders** | Orders, shipments, dispatch and withdrawals. |
| **Payments** | Payments, refunds, invoices, credit notes, VAT reports and tax exemptions. |
| **Customers** | Customers, companies, sales partners, territories, commission, invitations and reviews. |
| **Conversations** | What visitors and customers wrote to the AI assistant, the insights and the recommendations from it. |
| **Settings** | Store settings, store information, e-mails, customer fields, payment and shipping methods, taxes and customer groups. |
| **Connections** | Keys, webhooks, PunchOut, system accesses and what AI agents did. Whoever manages this can let other systems into the store. |
| **System** | Updates, repairs, system variables and the record of what staff did. |
| **PHP code** | Calculations written as PHP, and connectors. It runs on your server with full access: for developers only. Changing a calculation also needs the catalogue on Manage. |

Your store may have areas of its own, added by its developer.

## The separate rights

Four rights are never part of an area. Tick them one by one:

- **Approve accounts** — decide on sales partner and company accounts, changes to company details, the use of AI agents and system
  accesses.
- **Approve AI agent orders** — decide on orders an AI agent placed that the store holds back.
- **Price quotes** — set, release or refuse the prices of a quote.
- **Export and erase personal data** — download or anonymise everything stored about a person. Anonymising cannot be undone.

## Set up a role

1. Open **Permissions**. The part **Roles** shows every role and what it may do.
2. Use a ready-made role where one fits: Catalogue editor, Quote desk, Order desk, Finance, Customer service, Store manager,
   Regional sales managers and Store approvers. Click it to look at it or change it.
3. For a role of your own click **New role**, name it and choose what it starts from.
4. Set each area and tick the separate rights. **In short** says in sentences what the role may do.
5. Click **Save and close**. It counts at once, for everybody who has the role.

A role is a user group on Joomla, a role on WordPress and an admin role on Magento. You may also change it there; this screen
shows the change. On Laravel and Symfony the roles are the back office's own and this screen is where they are made. On Joomla a right set to **Denied** wins over every other group. The screen shows it as locked.

**Store approvers** decide on the website and never see the back office. **Regional sales managers** work for their own sales
partners only, whatever other roles they have.

## Give somebody access

1. Click **Give somebody access**, or **Add people** on the page of a role.
2. Enter name and e-mail address, choose the roles and add a note if you like.
3. Click **Send invitation**.

The person gets an e-mail with a link that works once. They set a password, can add a passkey or an authenticator app, and start.
Somebody who already has an account gets the roles at once and an e-mail that says so. Open invitations are listed under
**People**, where you can send them again or withdraw them.

You can give only rights you have yourself.

## What a person needs

A role alone is not always enough. On a person's page, **What … needs** lists what has to be in place: an account that is not
blocked, an e-mail address, the right to sign in where they work, and the Approvals page in the menu of your website. Where
something is missing, a button puts it in place. The list of people and **Who handles what** show it too.

A button that gives a right gives it to the role, so everybody with that role gets it.

## Who handles what

Here you choose who is told about each kind of request and decides on it: new accounts, changes to company details, the use of AI
agents, system accesses, orders of AI agents, prices of quotes and recommendations. Somebody named here decides on this kind only,
also without a role. Only somebody who has the right for a kind can choose the people for it.

If you name nobody, everybody with the right decides.

On Magento you name administration users whose role opens CBX, no customers. **Deciding on the website** below the lists lets
them sign in on the page Approvals of your website and decide there
([how it works](../commerce/decide-approvals.md#on-magento-sign-in-on-the-website)).

## Somebody lost their passkey or app

They first use a backup code, or **Ask for help** on the sign-in page. To reset the sign-in, open the person under **People**, make
sure who is asking, by phone or in person, and reset it. Their old passkeys, app and backup codes stop working, and they get a link by
e-mail to set up new ones. The link works once, for 24 hours, and only with their password.

**The device was stolen** also signs them out everywhere and pauses their keys. Nobody can reset themselves. The only full
administrator of a store needs a command on the server: `cbx:signin:reset` (on WordPress `wp cbx signin reset`, on Laravel `php artisan cbx:signin:reset`, on Symfony `bin/console cbx:signin:reset`). A second full administrator avoids that.

Whether staff must use a passkey or an app is a setting: **Settings > Sign-in security**.

## Assistants and keys

The back-office assistant, a connected Claude app and a personal key never do more than the person they work for. When a role loses
a right, they lose it at once. See [Manage keys](manage-api-tokens.md).

## Good to know

- Full administrators of your website may do everything, whatever is set here. So nobody can lock the store out.
- After the update to version 4.2 your existing groups may do what they did before. Conversations go to the groups that
  could see all recommendations. Connections, System and PHP code are for full
  administrators until you give them to a role. The dashboard shows what to look at.
- Role changes made here are listed under **Staff activity**.
- What customers may do is set in their customer group, not here.
