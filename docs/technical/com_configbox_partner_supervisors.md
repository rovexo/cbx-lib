# Sales partner supervisors: roles, document visibility, colleague management

What a sales partner's person may see and do, and how a supervisor looks after the colleagues. For the
admin's view see `admin-guide/commerce/work-with-sales-partners.md` (section *Employees and
supervisors*); for the partner's, `customer-guide/look-after-your-colleagues-as-a-supervisor.md`.
Source references are point-in-time (component **3.8.265**, December 2026); verify against the code.

## The pieces

| Piece | Where |
|---|---|
| Rules, reading, changing | the services under `src/Customer/Partners/`: `PartnerTeamRoles`, `PartnerDocumentVisibility`, `PartnerColleagues`, `PartnerSupervisors` (what a supervisor may do), `PartnerTeamChanges` and `PartnerTeamRemovals` (what the store does), `PartnerTeamInvitations`. `ConfigboxCommerce2PartnerTeam` (`helpers/commerce2partnerteam.php`) keeps the old names and passes each call on |
| Schema | `helpers/updates/3.8.265.php` |
| Visibility | `Commerce2QuoteService::visibilityCondition()` / `getQuotesOpenForLines()`, `Commerce2CommissionService::getPartnerTotals($partnerId, $ownOfPartyId)`, the customers tab's counts (`ConfigboxViewCommerce2Partner`) |
| Partner area Company tab | `views/commerce2partner/tmpl/tab_company.php`, which renders `colleagues.php` (and that `colleague_roles_help.php`) with `renderView()`; acts in `ConfigboxControllerCommerce2Partner::runColleagueAct()` |
| Invitations | `ConfigboxInvitationHelper::invite(..., $inviterPartyId)`, `acceptsWithAccount()`, `acceptWithAccount()`, `joinCompany()`; landing page state `join` |
| Suspension | D's `#__cbx_party_relationship.suspended_at` and `ConfigboxCommerce2Mandate::setSuspension()` / `isSuspendedPlatformUser()` (no longer limited to rows with a `role`) |
| Back office | `ConfigboxModelCompanyUsers::getPartnerRoleListValue()`, `companies.setPartnerRole`, `companies.liftMemberSuspension` (both kinds), `configbox/companyRecord` (`.cb-partner-role-change`) |
| Settings | `partner_employee_visibility` (own), `partner_colleague_approval` (0) - Commerce settings store |
| Company field | `#__cbx_company.employee_visibility` (`inherit` / `own` / `all`), propdef in `ConfigboxModelCompany` |
| API | `member.partnerRole`, `company.employeeVisibility` (read and write), `cbx_shop_get_account` → `salesPartner.role`, `salesPartner.seesDocuments` |

## Where the role lives - and why not in `role`

`#__cbx_party_relationship.partner_role` on the person's `works_at` row to the partner: `supervisor`, or
NULL for an employee. The existing `role` column stays the mark of a **buying company's** member:
`ConfigboxCommerce2Mandate::getMembership()`, `getMembers()`, `getColleagueIds()` (which widens
`visibilityCondition()` to colleagues), the mandate limits, the approvals and the API's `member.role`
enum all read `role IS NOT NULL` that way. Putting `supervisor` there would have turned every partner
employee into a buying-company member who sees colleagues' documents through the mandate path.

The row is the right place for the rest too: D's suspension (`suspended_at`) is on it, it is what the
`member` API resource and the `member.changed` webhook represent (a role change emits `member.changed`
with the `partnerRole` diff for free), and it is deleted when the person leaves.

## Who sees what

`ConfigboxCommerce2PartnerTeam::seesAllDocuments($partyId)`:

- true for anybody who is no approved partner's person, for the organization party itself, and for a
  supervisor who is not suspended;
- false for a **suspended supervisor**, whatever the employees see
  (`PartnerTeamRoles::isSuspendedSupervisor()`): they cannot sign in, but an API key or a job that still
  asks for them gets their own documents only. `mayWorkOnPartnerQuote()` answers false for them on
  every quote, their own included. A suspended employee is as before: the partner's visibility;
- otherwise the partner's `employee_visibility`, `inherit` → setting `partner_employee_visibility`.

When false, `visibilityCondition()` returns only
`ConfigboxCommerce2PartnerTeam::ownDocumentsCondition()` - it drops the company's org party from
the acting ids, the owned-customer subquery and `sales_partner_id = <partner>`, each of which alone
would expose the whole company. "Own" is:

| Part | Tables | Why |
|---|---|---|
| `author_party_id = <person> OR customer_party_id = <person>` | both | raised or bought it |
| `author_party_id IN (<systems the person set up>)` | both | a partner system works for whoever set it up (`#__cbx_machine_access.owner_party_id`, `kind = 'partner'`, any status - `ConfigboxMachineAccess::getSystemPartyIdsOwnedBy()`) |
| `approval_status = 'pending' AND approval_requested_by_party_id IN (<the partner's systems>)` | quote | whoever is asked to decide must see what they decide. Every non-system person of the partner decides a partner system's parked order (`ConfigboxMachineAccess::getDeciderPartyIds()`); `getSystemPartyIdsDecidedBy()` is its inverse - keep the two in step |
| `approval_decided_by_party_id = <person>` | quote | what they decided stays theirs to see (and `accept()`, which `decide()` calls after flipping the status, reads the quote through this) |
| `approved_by_party_id = <person>` | order | the order their approval placed |

The approval parts need to know the table, so `visibilityCondition($partyId, $alias, $document)` takes
`quote` / `order`; every caller whose table is known passes it (the partner and customer views build
one condition per table). Without it only the shared parts are written - safe on either table, blind
to approvals. Actions on a quote (copy to cart, amend, buyer details, customer prices) pass nothing:
an approver reads and decides, they do not edit.

The owner part is one of the shared parts, so it reaches further than reading - on purpose, since the
system works for the person who set it up: they may also act on the system's open quotes (copy to
cart, amend, "Add to a quote" via `getQuotesOpenForLines()`, buyer details), and their Overview
earnings (`getPartnerTotals($ownOfPartyId)`) count the system's orders.

Who decides was deliberately not narrowed to supervisors: an ordinary colleague was the decider before
supervisors existed, and a store that runs every partner on `own` would otherwise have nobody below
the supervisors able to clear a system's order. Under `own` an ordinary employee therefore sees a
system's quote only while it waits for them and afterwards as one they decided; the owner and the
supervisors see all of the system's documents.

**Buying companies** need none of this: their members see each other's documents through
`getColleagueIds()`, a company's system account joins as a `buyer` member (so its documents are the
company's), and the approvers are members - visibility already follows the decider set.

Every reader that goes through `visibilityCondition()` follows: the
partner area's overview, quotes and orders lists, the document pages and their PDFs
(`ConfigboxModelQuote::getQuoteForParty()` / `ConfigboxModelSalesOrder::getOrderForParty()`), `/v1/my/*`
(`ConfigboxApiMy`), the MCP tools (`ConfigboxAgentCommerce`, `ConfigboxStorefrontCommerceHelper`),
approvals, spec search. Three readers that do not go through it narrow on their own:

| Reader | Narrowing |
|---|---|
| `Commerce2QuoteService::getQuotesOpenForLines()` ("Add to a quote") | `AND` own-documents condition |
| `Commerce2CommissionService::getPartnerTotals()` (Overview earnings, `cbx_shop_get_account`) | optional `$ownOfPartyId` |
| The customers tab's per-customer quote/order counts | `AND visibilityCondition()` |

The **customers** list is not narrowed: customers belong to the company (`owner_agent_party_id` is the
org party), and every employee may quote for every customer.

Documents the seed data raised in the company's own name (author = org party) are seen by supervisors
only once a partner is on `own`.

Webhooks are not affected: they go to the store's endpoints, not to a partner's people. The back
office (Quotes, Orders, the company's card) shows a partner's documents unchanged.

### Migration default

3.8.265 adds `employee_visibility` with default `inherit` and, in the same run, writes `all` (every
colleague sees every document) on every existing `sales_partner` row. The setting's
default `own` therefore reaches only partners made afterwards. Nobody is made a supervisor by the
update. (The alternative - `own` everywhere and every existing employee a supervisor - was rejected:
it would silently give every existing employee invite, suspend and remove powers over their
colleagues.)

## The rules of changing

Shared by the supervisor's tab and the back office (`setRole()`, `setSuspended()`):

- a role is `employee` or `supervisor`;
- **a partner that has an active supervisor keeps one**: demoting or suspending the last active one is
  refused (`PartnerTeamRoles::isLastSupervisor()`), also for staff. The store's Remove takes the last
  supervisor out only when they have no quotes and orders (below);
- a supervisor never acts on their own account (`PartnerSupervisors::needPartnerToActOn()`), and must be an
  active supervisor of an approved partner (`PartnerSupervisors::needPartnerOf()`, old name `assertSupervisor()`).

**Remove** (`remove()` by a supervisor, `removeByStaff()` from the Employees list): `removeByStaff()` hands
over to another active supervisor of the partner. Where there is none and the person wrote a quote or an
order (`hasDocuments()`), it refuses with `PARTNER_TEAM_REMOVE_NO_SUPERVISOR` (a `KenedoValidationException`,
shown by the list) and the person stays - also the last supervisor, so
that the documents always have somebody who can work on them. Somebody with nothing to hand over leaves all the
same, with `member.removed` told and their machine access ended. In one transaction the leaver's documents get `handed_over_from_party_id` /
`handed_over_at` (first hand-over only) and the receiving supervisor as `author_party_id` - the
**customer is left alone**, it is the partner's customer; then the `works_at` row and the
`cbx_company_user` row go. Afterwards `ConfigboxCommerce2Mandate::endMachineAccessOf()` revokes API
tokens, OAuth refresh tokens and codes, personal system accesses. `member.removed` is emitted.

## Inviting

`ConfigboxCommerce2PartnerTeam::invite()` refuses an address that works for this partner or another
one, then calls `ConfigboxInvitationHelper::invite()` with kind `sales_partner`, the partner, the role
(stored in `cbx_invitation.role` - `supervisor`, or NULL for an employee), the supervisor's name and
`invited_by_party_id`. With an inviter party:

- an **existing account is not added at once** (staff invitations still are): it gets the link like
  anybody. The mail says "accept with the account you have" when
  `findAccountWithoutLinking()` finds one.
- The landing page (`ConfigboxControllerInvitation`) shows state `join` for such an invitation
  (`acceptsWithAccount()`): signed out, a sign-in button that returns to the link; signed in as the
  invited address, **Join the company** posts to `acceptWithAccount()`, which burns the token
  (`UPDATE … WHERE token_hash = …`, the same once-only rule as `accept()`), joins and redirects to the
  partner area. Signed in as somebody else: refused, the token stays.
- `joinFromInvitation()` (`PartnerTeamInvitations::join()`) first asks that the company is a sales partner
  with status `approved`: an invitation to a paused (or not yet approved) partner, or to a company that is no
  sales partner, joins nobody and makes no pending row - `PARTNER_TEAM_JOIN_PAUSED` /
  `PARTNER_TEAM_NOT_A_PARTNER` as a `KenedoValidationException`. `acceptWithAccount()` hands the link back, so
  it works again once the partner is active. Then: with `partner_colleague_approval = 1` the person gets a **pending**
  `cbx_company_user` row naming the partner (`company_id`, note "Invited by …"), the store is notified
  like for an application, and `decideEmployee()` approves them; otherwise `addPersonByCbUser()` and,
  for a supervisor invitation, `partner_role = 'supervisor'`.

## Last sign-in

`KenedoPlatform::getUserLastSignIn($userId)` is an optional platform method (Joomla: `lastvisitDate`).
Callers ask `method_exists()` first; WordPress and Magento show a dash until they implement it.

## Seed data

`sampledata/definition.php`: Alpenland Vertrieb GmbH has `'employeeVisibility' => 'own'`; the accounts
section's `partnerRole` makes `test-automation-partner@`, `test-automation-partner-quoteonly@` and
the `sales-partner` account supervisors, and the `sales-partner-employee` account ("Lena Brandstätter") an
employee whose `ownDocuments` (4 quotes, 2 orders) are taken over from the company's newest documents
without a named maker. `tools/setup-shared-accounts.php` creates that login.

## Tests

`tests/specs/frontend/partner-supervisors.spec.ts` (PSV-01 … PSV-07).
