# com_configbox — System accesses for purchasing and ERP systems

A company's purchasing system, ERP, iPaaS flow or self-hosted agent works in the shop without a person
at a browser. Until 3.8.145 such an access existed only as an OAuth machine client the store made by hand
(`ConfigboxOauthHelper::createMachineClient()`) or a PunchOut account made on the CLI
(`configbox:punchout:account`), and the customer read "contact us". Now the customer asks for it (or sets it up) in their own
account, the store approves it like any other account request, and the access is a member of the
customer's company with its own limits.

Since 3.8.145. Code: `helpers/machineaccess.php` (`ConfigboxMachineAccess`,
`ConfigboxMachineAccessMail`), `src/Agents/Controllers/MachineAccessController.php` (customer tasks),
`src/Agents/Controllers/MachineAccessesController.php` + `views/machineaccesses` (back office),
`views/agentaccess/tmpl/systems.php` (the customer's part of the AI agents page),
`views/companies/tmpl/machinerequest.php` (the Account requests card). Table: `#__cbx_machine_access`
(migration `3.8.145`).

## 1. The model

One row of `#__cbx_machine_access` is both the request and the access:

| Column | |
|---|---|
| `kind` | `company` (a buying company's administrator asked), `partner` (a sales partner's person asked), `personal` (a customer without a company) |
| `company_party_id`, `owner_cb_user_id`, `owner_party_id` | whose it is, who asked |
| `name`, `software`, `purpose`, `contact_name`, `contact_email`, `volume` | the request |
| `powers` | `read` (shop:view), `quotes` (+ shop:manage), `orders` (+ shop:order, where the company may order) |
| `order_limit_net`, `order_limit_month_net` | only with `orders`; NULL = no limit |
| `ip_allowlist` | addresses / CIDR ranges, one per line; NULL = any |
| `punchout_protocol` | NULL, `cxml` or `oci` (not with `read`) |
| `status` | `pending` → `active` / `declined`; `active` / `pending` → `revoked` |
| `service_cb_user_id`, `service_party_id`, `client_id`, `punchout_account_id` | what activation made |
| `requested_at`, `decided_at`, `decided_by_user_id`, `decision_note`, `activated_at`, `secret_set_at`, `revoked_at`, `revoked_by` | the history the back office shows |

**Who may set one up** (`getContext()`): a buying company's member with role `admin`; any person of an
approved sales partner; a customer without a company for themselves. Never a service account itself,
never an account the company denied AI agents (`ConfigboxAgentAccess::isDeniedByCompany()`), never a
blocked account.

**Whether it needs approval** follows the AI agent setting (`ConfigboxMachineAccess::getMode()`, which asks
`ConfigboxAgentAccess::resolve()`, so the levels of customer group, company and person count): `everyone` sets it up at once (the secret is
shown once on the page), `on_request` files it for Account requests, `none` / switched off offers
nothing. Who decides: staff, and regional sales managers where the store lets them decide requests
(`ConfigboxAgentAccess::mayDecideRequest()`, `TASK_SWITCHES` `requests`) - called through a
`method_exists` guard; the regional manager's decision is
not covered by a test here.

## 2. What activation makes

For `company` and `partner` accesses, a **service account**: a host user with the undeliverable address
`system-<id>-<random>@systems.invalid` and an unknown password (PunchOut's `startSession()` signs in a
host user, and dozens of queries join on `platform_user_id`, so an account without a host user was not
an option), the ConfigBox user linked to it, and a `works_at` relationship to the company
(`ConfigboxCommerce2Partner::addPersonByCbUser()`). Its party carries the access's name and the
technical contact's e-mail, so "placed by" lines and approval mails reach a person, never the reserved
address. The service account's agent use is set to enabled. A `personal` access uses the owner's own
account.

Then an OAuth **machine client** (`cbxm_…`, `ConfigboxOauthHelper::createMachineClient()`) bound to that
account with the scopes of `powers`, and with PunchOut a `#__cbx_punchout_account` whose identity is
`<company-slug>-<access id>`.

**Limits.** A company's system is a **buyer**: its limits are written to its membership
(`#__cbx_party_relationship.order_limit_net` / `order_limit_month_net`), so above them the company's
approvers decide exactly as for a human buyer (`company_limit`, `company_month_limit`). A partner's or
personal system carries them on the client (per order) and on its `#__cbx_agent_connection` row (per
month), the AI agent mechanism (`connection_limit`, `connection_month_limit`). Because a system cannot
sign in to approve, `Sales\Approvals\Company\DecisionRights::getBlocker()` (old name
`ConfigboxCommerce2Mandate::getDecisionBlocker()`) and `ApprovalMails::tellApprovers()` ask
`ConfigboxMachineAccess::getDeciderPartyIds()`: for a partner's system the partner's other (non-system)
people decide and are mailed.

**Who sees a partner system's documents.** Where the partner's employees see only their own quotes
and orders (`employee_visibility = own`), a system's documents are seen by the partner's supervisors,
by the person who set the system up (`owner_party_id`; `getSystemPartyIdsOwnedBy()`), and - while a
quote waits for an approval - by everybody who may decide it (`getSystemPartyIdsDecidedBy()`, the
inverse of `getDeciderPartyIds()`), who then keeps the quote they decided and the order it became.
Details: `com_configbox_partner_supervisors.md`, "Who sees what". A company's system needs none of
this: as a `buyer` member its documents are the company's, which every member sees.

**Secrets.** Approval by the store makes a random secret nobody sees (the hash is kept so the OAuth
prune never removes the client); the customer creates the one they use (`newSecret()`). A secret is
shown once: it is parked in the session (`SECRET_SESSION_KEY`) and the next page rendering takes it.

**Two live secrets - the overlap.** When the customer creates a new secret they choose what happens to
the old one: it stops at once, or it keeps working for 1 hour, 1 day (the default), 3 days or 7 days
(`client_secret_prev_hash` / `client_secret_prev_until` on the client,
`secret_prev_until` on the access; `ConfigboxOauthHelper::machineSecretMatches()`). Without an overlap
every token the old secret fetched is revoked at once; with one they run out by themselves (an hour at
most). The page shows "The previous secret still works and ends at ...". The PunchOut secret has the
same choice (`punchout_prev_until`). The rotation mail and the `machine_access.secret_rotated` event
name the end of the overlap.

**How the system signs in** (`auth_method`, switched on the page under "How the system signs in";
`setSignIn()`; switching ends what the system used before at once):

| Method | The system sends | For |
|---|---|---|
| `client_secret` (default) | client ID and secret, `client_secret_basic` or `client_secret_post` | most ERPs, SAP BTP / Integration Suite, Business Central, iPaaS |
| `private_key_jwt` (RFC 7523) | a JWT signed with its private key as `client_assertion` (`client_assertion_type` = `urn:ietf:params:oauth:client-assertion-type:jwt-bearer`) | the MCP client-credentials extension, Entra-style setups; no shared secret exists |
| `api_key` | the key in the header `X-CBX-Api-Key` on every call, no token request | Power Automate / Power Platform custom connectors, which cannot do client credentials |

`private_key_jwt` (`helpers/clientassertion.php`, `ConfigboxClientAssertion::verify()`): `iss` = `sub` =
client ID; `aud` = the token URL or the issuer; `exp` at most one hour ahead (60 s leeway), `nbf` / `iat`
respected; `jti` required and accepted once (`#__cbx_idempotency_keys`); RS256/384/512 or ES256/384.
The public key is registered as PEM (RSA ≥ 2048 bits, EC P-256/P-384) or as a JWKS URL. A JWKS is
fetched over https from the public internet only (`ConfigboxRemoteFileHelper::checkPublicUrl()`, the
address pinned, no redirects, 64 KB, 5 s), cached for an hour and fetched again when an unknown `kid`
arrives (at most once a minute). The AS metadata lists `private_key_jwt` and the algorithms.

API key: a long-lived token (`mintForOauth`, ten years) of the access's client and scopes, stored as
`api_key_token_id`; "New API key" replaces it at once. `ConfigboxControllerApiv1::getBearerToken()`
reads `X-CBX-Api-Key` when there is no `Authorization` header, so it works on MCP and on the REST API
alike, and the address list, the limits and the scopes are the same as for a token. In a Power
Automate custom connector: security type "API Key", parameter name `X-CBX-Api-Key`, location Header.

**Addresses.** `isAddressAllowed()` checks `REMOTE_ADDR` (never a forwarded header) against the list:
at the token endpoint (`issueForMachineClient()`, `unauthorized_client`) and on every authenticated API
and MCP call (`ConfigboxControllerApiv1::authenticateAnyScope()`, 403 `ADDRESS_NOT_ALLOWED`). Behind a
proxy that rewrites `REMOTE_ADDR`, configure the web server to restore the client address.

**Revoke.** Switches the client off (with its tokens), unpublishes the PunchOut account, ends the
service account's membership (`valid_to`), status `revoked`. Quotes and orders stay.

## 3. Mails and webhooks

Mails go to the person who asked and the technical contact (`customerRecipients()`); the store's
request notice to `ConfigboxAgentAccess::getRequestNotifyAddresses()` (or `getNotifyAddresses()`).

| Webhook event | When |
|---|---|
| `machine_access.requested` | a request is filed (also for an instant setup) |
| `machine_access.decided` | the store approved or declined (`what`: approved / declined) |
| `machine_access.created` | the first client secret exists (instant setup, or the customer's first secret after approval) |
| `machine_access.secret_rotated` | a later client secret, any PunchOut secret, a new API key (`what`: client / punchout / api_key; `previousUntil`: the end of the overlap, or null) |
| `machine_access.revoked` | ended (`what`: customer / store) |

Canonical envelope (`ConfigboxWebhookEvents::emit()`): `resourceType` `machine-access`, `resource` = the
access as `GET /cbx-api/v1/commerce/machine-accesses/{id}` returns it, `context.what` - never a secret.

## 4. What the customer enters in their system

`getSetupValues()`: token URL (`/cbx-api/oauth/token`), client ID, grant `client_credentials`, auth (per sign-in method: `client_secret_basic` / `client_secret_post`, `private_key_jwt` with the
audience and algorithms, or the API key header), scope, resource / MCP URL (`/cbx-api/mcp`), REST base
(`/cbx-api/v1/`), AS metadata (`/.well-known/oauth-authorization-server`), and with PunchOut the URL
(`/cbx-api/punchout/cxml` or `/oci`) and identity. The token endpoint ignores `audience` and `resource`
(the token is always for this MCP resource) and scope values that are not storefront scopes (Entra's
`<resource>/.default`); a storefront scope the client does not hold is still `invalid_scope`.

"Check the setup" (`checkSetup()`) walks the gates a call passes — active, client valid, a secret
created, the shop lets the account use agents, the account is in the company, the address list — the
secret itself cannot be checked (only its hash is kept), so the page also shows a curl line.

## 5. Research: what buyer systems and agents expect (2026-12-13)

**The main finding.** In every procurement suite documented, the PunchOut cart is a requisition or
quote; the binding order arrives later as a **cXML OrderRequest** POSTed to the supplier's order URL.
D365 SCM: the external catalog exists "to collect quote information and not to place a real order"
([MS Learn](https://learn.microsoft.com/en-us/dynamics365/supply-chain/procurement/set-up-external-catalog-for-punchout));
Coupa sends an OrderRequest when the PO is generated
([Coupa](https://docs.coupa.com/en/supplier-documentation/coupa-for-suppliers/supplier-integration-resources/cxml-examples/purchase-orders-and-punchouts/send-purchase-orders-using-cxml));
Oracle Fusion sends OrderRequest, change and cancel
([Oracle](https://docs.oracle.com/en/cloud/saas/supply-chain-and-manufacturing/25b/facmm/toc.htm)).
This was the largest gap at the first round; since 3.8.145 ConfigBox takes the OrderRequest
(`com_configbox_punchout.md` §4) and sends confirmations, ship notices and invoices back (§5 there).

**OAuth client credentials.** RFC 6749 requires `client_secret_basic`, allows the body
([§2.3.1](https://www.rfc-editor.org/rfc/rfc6749#section-2.3.1)); clients add `audience` (Auth0,
[docs](https://auth0.com/docs/api/authentication/client-credential-flow/get-token)), `scope=<resource>/.default`
(Entra, [docs](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow)),
`resource` (MCP, [2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)).
SAP BTP destinations and Integration Suite ask for token service URL, client ID, secret, client
authentication and optional scope ([SAP tutorial](https://developers.sap.com/tutorials/btp-integration-suite-oauth-integration-flow.html),
[SAP Cloud SDK](https://sap.github.io/cloud-sdk/api/v3/interfaces/sap-cloud-sdk_connectivity.Destination)).
Power Platform custom connectors do **not** support client credentials
([MS Learn](https://learn.microsoft.com/en-us/connectors/custom-connectors/connection-parameters)).
Business Central AL has `HttpAuthOAuthClientCredentials`
([BCApps](https://microsoft.github.io/BCApps/reference/system-application/Codeunit/System.RestClient.HttpAuthOAuthClientCredentials.html)).

**Dynamic registration (RFC 7591)** is not what ERPs do — every configuration surface read expects a
client ID and secret pasted in by an admin ([RFC 7591](https://datatracker.ietf.org/doc/html/rfc7591));
MCP 2025-11-25 ranks pre-registration first. Hence the admin screen, not DCR.

**MCP headless clients** use the OAuth Client Credentials extension
`io.modelcontextprotocol/oauth-client-credentials` (SEP-1046), which recommends `private_key_jwt`
(RFC 7523) and allows secrets, both sending `resource`
([extension](https://modelcontextprotocol.io/extensions/auth/oauth-client-credentials)). No host app
supports it yet ([client matrix](https://modelcontextprotocol.io/extensions/client-matrix)): headless
use means custom agents on the SDKs.

**Agentic commerce protocols.** ACP carries PO number, payment terms, approval and company fields
([spec](https://agenticcommerce.dev/docs/reference/checkout)) — the one that maps to ordering on
account (beta). UCP has net terms but no PO fields ([UCP](https://ucp.dev/specification/payment/extensions/terms/)).
AP2, Visa Trusted Agent Protocol and Mastercard Agent Pay are card-rail oriented and identify agents
with HTTP Message Signatures / Web Bot Auth ([AP2](https://ap2-protocol.org/),
[Visa TAP](https://developer.visa.com/docs/trusted-agent-protocol/trusted-agent-protocol-specifications),
[Cloudflare](https://blog.cloudflare.com/secure-agentic-commerce/)).

**Rotation and IP lists.** The norm is two live secrets with a bounded overlap: Gong 24 h–168 h
([Gong](https://help.gong.io/docs/rotate-an-oauth-client-secret)), Stripe up to 7 days
([Stripe](https://docs.stripe.com/keys)), Cloudflare 1 h–30 days
([Cloudflare](https://developers.cloudflare.com/changelog/post/2026-08-25-service-token-rotation-grace-periods/)).
**Decision (revised before release):** the customer chooses - "stops at once" stays available (and is what a
customer rotating after a leak picks), an overlap of 1 hour to 7 days is the default path (§2). SAP
advises against IP allow-listing for Business Network traffic
([SAP](https://support.ariba.com/item/view/82001)), so the list is optional.

## 6. Compatibility matrix (3.8.145)

"(inf.)" = inferred, not sourced (§5). "Tested" = covered by a spec that plays the buyer's side over the
cXML 1.2 / OCI 4.0/5.0 standards the system uses; **nothing here has been run against a live instance of the
system.** The sources are thin in places: Coupa's and SAP's pages were mostly blocked (search snippets),
Oracle's message list comes from table-of-contents titles.

### 6.1 Purchasing systems

| System | PunchOut | Purchase order in | Sign-in | Documents back | Covering specs | Verdict |
|---|---|---|---|---|---|---|
| **SAP Ariba / SAP Business Network** | cXML create / edit / inspect through the network | cXML OrderRequest through the network | the store's network account (ANID, shared secret), the buyer's ANID per customer | confirmation, ship notice, invoice to the network | PO-01..06 | **end to end** |
| **Coupa** | cXML create, inspect | cXML OrderRequest (sourced) | per-account identity + shared secret | ship notice, invoice (sourced inbound); confirmation sent | PO-01..05, MA-05 | **end to end** |
| **Oracle Fusion Procurement** | cXML (direct cXML supplier) | cXML 1.2.007 OrderRequest, cancel, change (sourced) | domain / identity + password = shared secret | ship notice, invoice, confirmation (sourced inbound) | PO-01..05 | **end to end** - a change is taken when it changes header data only |
| **Microsoft Dynamics 365 SCM** | cXML | cXML OrderRequest new (update / delete optional) | FROM / TO / SENDER + shared secret | it reads only the HTTP answer | PO-01..04 | **end to end** (PunchOut + order) |
| **SAP S/4HANA / SAP SRM** | OCI 4.0 and secure OCI 5.0, DETAIL / DETAILADD | IDoc / EDI or through Ariba (inf.) - **not built** | USERNAME / PASSWORD | - | frontend punchout, PO-08, PO-09, MA-13 | **PunchOut only** (with Ariba: as SAP Ariba) |
| **Jaggaer** | cXML or OCI | cXML OrderRequest (inf. from enablement terms) | shared secret (inf.) | invoice (sourced) | as Coupa / OCI | **PunchOut**; the order very likely works as for Coupa but its channel is not sourced - not counted |
| Odoo | add-ons only | custom | - | - | - | not counted |

**The count: four purchasing systems end to end** - SAP Ariba (SAP Business Network), Coupa, Oracle
Fusion Procurement and Microsoft Dynamics 365 SCM - via cXML PunchOut and purchase orders, with
order confirmations, ship notices and invoices sent back where the system takes them. **Plus two for the
PunchOut cart:** SAP S/4HANA / SAP SRM over OCI (incl. secure OCI 5.0) and Jaggaer over cXML or OCI
(Jaggaer's sign-in and order channel inferred). The purchase orders need the shop's own checkout
(`takesPurchaseOrders()`) or, **on Magento**, the setting that turns them into Magento orders
(`punchout_host_orders`, off by default): until it is on the count there is PunchOut carts only, and an
OrderRequest is answered 450 (see com_configbox_punchout.md).

How the count was made: a system counts only when (a) its order channel is sourced as cXML
OrderRequest, (b) its sign-in is one the specs cover (a per-account shared secret, or the supplier
network), and (c) the PunchOut operations it uses are tested. The limits that come with the strict
order rule hold for all four: one purchase order per PunchOut cart, the whole cart, the quantities of
the cart; a change order may change the reference, ship-to and bill-to only
(`com_configbox_punchout.md` §4.1).

### 6.2 ERPs, integration platforms and agents (not counted as purchasing systems)

| System | How it connects | CBX 3.8.145 |
|---|---|---|
| Business Central | AL HttpClient + OAuth2 (`HttpAuthOAuthClientCredentials`) | client credentials + REST / MCP - works (MA-01..04) |
| SAP BTP / Integration Suite | OAuth client credentials destinations | client credentials - works; foreign `scope` / `audience` / `resource` ignored |
| Power Automate / Power Platform | custom connector, no client credentials | API key in `X-CBX-Api-Key` (MA-11) |
| Generic ERP / iPaaS (REST) | OAuth client credentials | works (MA-01..04, MA-09) |
| Headless MCP agents | MCP + client-credentials extension | client secret or `private_key_jwt` with PEM / JWKS (MA-10) |
| ChatGPT ACP / Google UCP / AP2 | agentic checkout protocols | built separately (3.8.161): [agent commerce protocols](com_configbox_agent_commerce_protocols.md) |

## 7. Built, and later

**Built (3.8.145):** self-service request / instant setup per the agent-access setting; approval under
Account requests; service account as company buyer with limits; partner accesses (the partner's people
approve above the limit) and personal accesses; client credentials (Basic and post), tolerant of foreign
scope / audience / resource; `private_key_jwt` with PEM or JWKS; an API-key mode; two live secrets with
an overlap the customer chooses (client and PunchOut); optional IP / CIDR list at token and call time;
cXML and OCI PunchOut accounts with values for this site; purchase orders (cXML OrderRequest new /
update / delete), documents back with a delivery log, edit / inspect, secure OCI, the supplier network
account; the back-office screen *PunchOut and purchase orders*; "Check the setup" and last use; staff
list with history and revoke; the system as a "System" row on the company tab; mails; five webhook
events; agent activity rows under the system's name.

**Later:** orders by IDoc / EDIFACT (S/4HANA without Ariba); purchase orders that combine carts or change
quantities; `ConfirmationRequest type="detail"`; D365's `H_USERID` / `H_PASSWORD`; a first connection
to a live instance of each system.

## 8. Tests

- `tests/specs/api/machine-access.spec.ts` - MA-01..08 (request, approval, limits, secret, addresses,
  PunchOut values, revoke, the settings), MA-09 overlap, MA-10 `private_key_jwt` (PEM, JWKS, replay,
  audience, expiry, wrong key, short key, a JWKS on a private address), MA-11 API key (MCP and REST,
  address list, renew, switch back).
- `tests/specs/api/machine-access-systems.spec.ts` - MA-12 a sales partner's system above its limit, a
  colleague approves · MA-16 what the approver and the system's owner see under "only their own" · MA-13 OCI set up by the customer, end to end · MA-14 the five webhook events ·
  MA-15 a system's calls in the agent activity log.
- `tests/specs/frontend/machine-access-page.spec.ts` - FE-MA-01..05 (the page, the card, the secret,
  the buyer's view, overlap / sign-in method / the system on the company tab).
- PunchOut and purchase orders: `com_configbox_punchout.md` §9.

Seams in `src/Store/Controllers/TestAutomationController.php`: `getMachineAccessContext`, `requestMachineAccess`,
`decideMachineAccess`, `machineAccessSecret` (`which`, `overlap`), `machineAccessSignIn`,
`machineAccessSettings`, `revokeMachineAccess`, `getMachineAccess`, `jwksPublish` / `jwksServe`.
