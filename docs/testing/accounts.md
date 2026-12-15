# Accounts on the dev sites — one scheme for every platform

Every CBX dev site (Joomla, WordPress, Magento) carries the same set of accounts, with the same
e-mail addresses and the same role each. A test, a demo or a bug report that names an account then
means the same thing everywhere.

**Passwords are never written into a repository, a document or a message between sessions.**
Where each one comes from is stated below.

## Automation accounts (the E2E suites sign in as these)

| E-mail | Role | Notes |
|---|---|---|
| `test-automation-superuser@rovexo.com` | Host administrator with full access to the CBX admin | Joomla Super User · WordPress administrator · Magento admin user with the full-access role |
| `test-automation-customer@rovexo.com` | Ordinary shop customer, no company | One more per parallel worker: `test-automation-customer-w<N>@rovexo.com` (the suffix sits before the `@`; host username filters do not all accept `+`) |
| `test-automation-partner@rovexo.com` | **Supervisor** of the sales partner **Alpenland Vertrieb GmbH**, approved (sees all its documents) | New. The company may place orders and its quotes have automatic pricing |
| `test-automation-partner-quoteonly@rovexo.com` | **Supervisor** of the sales partner **Nordlicht Handel GmbH**, approved | New. The company may **not** place orders — covers the quote-only path |
| `test-automation-direct@rovexo.com` | Administrator of the direct-customer company **Musterbau Direkt GmbH** | New. A company that buys for itself, no sales partner |
| `test-automation-company-admin@rovexo.com` | "Katharina Leitner", administrator of the demo company **Nordwerk Anlagenbau GmbH** (quotes and orders on the B2B showcase products, an approval waiting) | New 2026-12-14. For the marketing pictures (`company-customer-area`); no spec signs in as it, so its documents stay. Same password as the other automation accounts |
| `test-automation-applicant@rovexo.com` | Shop customer with a sales-partner application waiting | New. Lets a spec approve or decline without creating the request first |
| `test-automation-regional-manager@rovexo.com` | **Back-office** user who is the regional sales manager of **Alpenland Vertrieb GmbH** | New. Signs in to the administration, not the shop; sees only that manager's sales partners. Same password as the other automation accounts |
| `test-automation-backoffice@rovexo.com` | **Back-office** user who may open ConfigBox and may **not** edit its settings | New 2026-12-12. Joomla group **CBX Back Office**. Signs in to the administration; proves the permission "Edit ConfigBox settings". Same password as the other automation accounts |

Passwords: two secrets, as today — the superuser's and one shared by every other automation
account. They come from the environment (`CB_SUPERUSER_PASSWORD`, `CB_CUSTOMER_PASSWORD`) or from
the suite's gitignored `tests/config/secrets.local.ts`. The same two values are used on all three
platforms; whoever sets up a site copies them from an existing site's secrets file by hand.

Until the four new accounts exist on a site, the Joomla specs attach
`test-automation-customer@rovexo.com` to a partner company for the duration of a test. Specs move to
the dedicated accounts as they are touched.

## Martin's accounts (manual testing)

| E-mail | Role |
|---|---|
| `martin@rovexo.com` | Host administrator |
| `martin+customer@rovexo.com` | Ordinary shop customer, no company |
| `martin+sales-partner@rovexo.com` | **Supervisor** of the sales partner **Alpenland Vertrieb GmbH** - sees all its quotes and orders, invites, suspends and removes colleagues |
| `martin+sales-partner-employee@rovexo.com` | "Lena Brandstätter", an ordinary **Employee** of **Alpenland Vertrieb GmbH** (which says "Employees see: only their own") with 4 quotes and 2 orders of her own - sees only those |
| `martin+direct-customer@rovexo.com` | Administrator of the direct-customer company **Rasser Direct Test GmbH** |
| `martin+regional-manager@rovexo.com` | Back-office user who is the regional sales manager of **Nordlicht Handel GmbH** - sees only their own sales partners, those partners' customers, quotes, orders and account requests |
| `martin+account-approval@rovexo.com` | Website account in the group **Store approvers** (WordPress role `cbx_store_approver`) and the store's **default approvals recipient** (Settings › Approvals, row "Every kind") - decides account requests and the other store approvals on the website's Approvals page |
| `martin+quote-approval@rovexo.com` | Website account in the group **Quote pricing** (WordPress role `cbx_quote_pricer`); **Who prices requested quotes** = chosen accounts, with this one - gets the request e-mail and prices quotes on the website's Quotes page |

Password: the same as `martin@rovexo.com` on that site. A session setting these up **copies the
stored password hash of the site's own `martin@rovexo.com` user** to the new users; it never sees or
types the password. Hash formats differ per host, so a hash is only ever copied within one site.

On Joomla the username is the e-mail address. Where a host refuses `+` in a username (check before
assuming), keep the e-mail as above and use `martin-sales-partner` etc. as the username.

## Demo staff of the recommendation workflow (Joomla)

Fjordholm's people who work on the recommendations from the AI assistant's conversations, made by
the outer repo's `tools/setup-demo-recommendations.php` (with the settings and the demo
recommendations - see the comment at the top of that script). Back-office users in the Joomla group
**CBX Back Office**; random passwords, never printed - set one in Users › Manage to sign in as one.
Specs do not use them; specs use the automation accounts above.

| E-mail | Role |
|---|---|
| `ingrid.solberg@demo-fjordholm.example` | "Ingrid Solberg", customer experience lead: the **supervisor** (Route all recommendations through a supervisor = on) and the people of "The whole team" |
| `lars.berg@demo-fjordholm.example` | "Lars Berg": the people of "Catalog & marketing" |
| `jonas.lind@demo-fjordholm.example` | "Jonas Lind": the people of "Product owner" |
| `mette.dahl@demo-fjordholm.example` | "Mette Dahl": the people of "Developers" |

## Companies the accounts hang off

The companies named above are part of the unified sample data (`sample-data.md`): same names, same
territories on every platform. An account's company link, role, waiting request and regional manager
record are made by the `accounts` section of the sample-data seeder
(`configbox:sampledata:seed --section=settings,accounts`), the same code on every platform. What
stays with each platform is the **login**: the host user, its stored password and, for the regional
managers, the host's group. Order on a new site: languages, then the logins, then the seeder.

## Per platform

- **Joomla:** one script in the Joomla project makes and repairs every account in the two tables
  except the two host administrators and `test-automation-customer@…`, which the site and the suite
  set up themselves:

  ```bash
  ddev exec php tools/setup-shared-accounts.php        # main checkout, from the repo root
  # a worktree slot runs its own copy from its own directory:
  docker exec -w /var/www/html/.claude/worktrees/wt<N> ddev-cbx-joomla-web php tools/setup-shared-accounts.php
  ```

  - The script makes the logins and then runs the seeder's `accounts` section, which makes the four
    companies where they are missing - Alpenland Vertrieb GmbH and Nordlicht Handel GmbH (sales
    partners with territories; Nordlicht may not place orders), Musterbau Direkt GmbH and Rasser
    Direct Test GmbH (direct customers) - and switches Commerce to `eval` when it is off. The demo
    data (`tools/setup-demo-sales-partners.php`, the same seeder) uses the same companies.
  - **Passwords are copied, never typed:** the automation accounts get the stored hash of
    `test-automation-customer@rovexo.com` (the suite's customer secret), Martin's accounts the
    stored hash of `martin@rovexo.com`. A site without the source account skips that group and
    says so.
  - **Run it again after anything that resets Commerce.** The `resetCommerce2` test-automation task
    deletes every party and company; the logins survive, their company links do not. (The Joomla
    suite no longer calls it: its specs snapshot Commerce and remove only the rows they made -
    `snapshotCommerce2()` / `restoreCommerce2()`.) The script is
    idempotent and puts back what is missing: the companies, the links, the administrators' role,
    Nordlicht's "may not place orders", and the applicant's request back to waiting.
  - The suite reaches the accounts through `config.accounts.partner`, `.quoteOnlyPartner`,
    `.directCustomer`, `.applicant` (`tests/config/test.config.ts`; `CB_PARTNER_EMAIL`,
    `CB_PARTNER_QUOTEONLY_EMAIL`, `CB_DIRECT_EMAIL`, `CB_APPLICANT_EMAIL` override the addresses)
    and the fixtures `loginAsPartner`, `loginAsQuoteOnlyPartner`, `loginAsDirectCustomer`,
    `loginAsApplicant`. `tests/specs/frontend/shared-accounts.spec.ts` runs the script and proves
    each account signs in and lands where its role puts it. Existing specs still attach
    `test-automation-customer@…` to a company of their own.
  - `+` is accepted in a Joomla username, so every username is the e-mail address.
  - **The two regional managers are back-office users.** The script makes the Joomla group
    **CBX Regional Managers** (administrator login, ConfigBox's *Access Administration Interface*
    and its permission **Regional sales manager only**, nothing else of Joomla; added to the
    viewing level *Special*), puts `test-automation-regional-manager@…` and
    `martin+regional-manager@…` into it and nowhere else, and links each to a regional sales
    manager record through the record's **Back-office user** (`platform_user_id`, migration
    3.8.54 - the script stops when the column is missing). The automation manager looks after
    Alpenland Vertrieb GmbH, Martin's after Nordlicht Handel GmbH (which has no quotes or orders
    in the demo data). The demo data lets its own manager look after Alpenland only until the
    automation manager's login exists, so the two can run in either order. The suite reaches the
    account through `config.accounts.regionalManager` (`CB_REGIONAL_MANAGER_EMAIL`) and the
    fixture `loginAsRegionalManager`, which types the administrator login form;
    `tests/specs/backend/regional-manager-view.spec.ts` runs both scripts itself. What the account
    sees and why: `docs/technical/com_configbox_regional_manager_scope.md`.
  - **How the regional managers' group is set up** (one group, made by the script - do not make a
    second): title **CBX Regional Managers**, parent **Public** (so it inherits nothing), allowed
    *Administrator Login* in the global permissions, allowed *Access Administration Interface* and
    **Regional sales manager only** on ConfigBox, **denied** *Edit ConfigBox settings*, member of
    the viewing level **Special** (without it the administrator menu is empty). Its users belong to
    this group and no other.
  - **The back-office user without the settings.** The script also makes the group **CBX Back
    Office** (parent Public, administrator login, *Access Administration Interface* on ConfigBox,
    viewing level Special, **no rule** for *Edit ConfigBox settings* - reset to "not set" on every
    run) and `test-automation-backoffice@…` in it. The suite reaches it through
    `config.accounts.backOffice` (`CB_BACKOFFICE_EMAIL`) and the fixture `loginAsBackOffice`;
    `tests/specs/backend/backoffice-permissions.spec.ts` runs the script itself.
  - State on 2026-12-12: run and checked on the worktree slot `wt1`. The main site has
    `martin+sales-partner@…` and `martin+direct-customer@…` from an earlier one-off; running the
    script there adds the rest.
  - **Invitations make accounts of their own.** `tests/specs/backend/invitations.spec.ts` invites
    `invite-<stamp>-…@example.test` addresses, reads the e-mails from Mailpit (shared by all
    slots, hence the stamp), accepts them in a signed-out browser and removes the host users, shop
    customers, parties and companies it made. None of the shared accounts is invited or changed.
    The host account is made by `createPlatformUser()` at the moment the person sets a password
    (`tests/specs/cli/platform-user.spec.ts` pins that seam);
    `docs/technical/com_configbox_invitations.md` has the rest.
- **WordPress:** shop accounts are WordPress users; the CBX customer row is linked by
  `platform_user_id`.
- **Magento, accounts that decide or price for the store:** no website groups there - a Magento customer
  has exactly one customer group, and that one decides prices. The permission is the customer attribute
  **ConfigBox permissions** (`cbx_permissions`: `approvals`, `price_quotes`). The links Approvals and Quotes
  come from the module (header menu under the customer's name, account navigation), not from menu items.
  `tools/setup-shared-accounts.php --staff-only` in cbx-magento sets up `martin+account-approval`,
  `martin+quote-approval` and `martin+approver` (both permissions).
- **Magento:** CBX users are Magento customers, never admin users. The automation superuser is a
  Magento admin; how a Magento customer becomes a CBX company person is part of the Magento
  sales-partner design and decides how the partner and direct-customer accounts are created there.
