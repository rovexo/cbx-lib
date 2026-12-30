# The deal pipeline on sales partner quotes (`Commerce2DealService`)

> **Since:** 3.8.250 · **Code:** `helpers/commerce2deal.php`, `src/Sales/Models/DealStagesModel.php`, migration
> `helpers/updates/3.8.250.php` · **Last reviewed:** 2026-12-14

## Why

A sales partner's quote is the partner's **offer to its own customer**. The customer may
accept it; the partner moves it through quote stages of its own, with the statuses open, won and lost and an
expected close date. The structure suits CRM systems such as Pipedrive and Salesforce.

So every sales partner quote carries a **deal** - the partner's sales tracking towards its customer - kept
apart from the quote's own `status`:

| | `status` (the document) | the deal (the partner's sale) |
|---|---|---|
| Values | requested, draft, sent, accepted, declined, returned, expired, converted | `open`, `won`, `lost` + a stage |
| Who moves it | the store, the buyer, the validity date, accepting | the partner (area, API), and conversion to an order (won) |
| Who sees it | everybody the quote is for | the partner that raised it and the store - never the partner's customer |

A closed deal that was not won is stored and served as **`lost`** (label *Lost*, the close button *Close as
lost*): in CRM vocabulary both outcomes are "closed" (Salesforce `IsClosed`, Pipedrive `close_time`), so a
status named `closed` would be ambiguous. `deal_closed_at` is set for won and lost alike.

## Data

**`#__cbx_deal_stage`** - the store's pipeline: `id`, `stage_key` (unique, `[a-z0-9_]`, the stable id an
integration maps by), `ordering`, `probability` (0..100, the default a deal gets on entering), `published`,
`created_at`, `updated_at`. The title is translatable (`cbx_strings` (old name `configbox_strings`) type **150**). Seeded with
`qualified` 10, `offer_sent` 30, `negotiation` 60, `verbal_agreement` 80. Admin: **CBX › Commerce › Deal
stages** (`admindealstages`, capability `settings`). Entity API: `deal-stage`.

**`#__cbx_quote`** - `deal_stage_id` (FK, `ON DELETE SET NULL`), `deal_status` (open | won | lost; NULL for a
quote without a partner), `deal_probability`, `deal_expected_close_date`, `deal_lost_reason` (≤ 255),
`deal_stage_changed_at`, `deal_won_at`, `deal_lost_at`, `deal_closed_at`. All nullable; indexed by status
and stage. The migration gave every existing partner quote a deal: converted ones won (at the last stage),
the rest open at the first stage.

## Rules (`Commerce2DealService::update()`)

One method for every way in - the partner area (`ConfigboxControllerCommerce2Quotes::setDeal`, act `deal`),
the REST action `POST /commerce/quotes/{id}/deal`, and conversion (`markWonOnConversion()`, called from
`Commerce2ConvertService::convert()`):

- A new partner quote starts **open at the first active stage** (`initDeal()`, from
  `Commerce2CommissionService::applyToDocument()` when the partner is stamped on the quote).
- A **stage change** needs an open deal (else 422 "Reopen it ..."); it sets `deal_stage_changed_at` and the
  stage's probability.
- **Won** - probability 100, `deal_won_at` = `deal_closed_at` = now, lost reason cleared.
- **Lost** - probability 0, `deal_lost_at` = `deal_closed_at` = now, the reason kept.
- **Open again** - outcome times and reason cleared, the stage's probability. Refused for a quote that
  became an order: it stays won.
- **Expected close date** - `YYYY-MM-DD`, `''` clears it. **Probability** - 0..100 on an open deal, until
  the next stage change.
- Every change touches the quote (`ConfigboxCommerceTouch::quote()`), so `updatedSince` polling sees it.
- The partner may change only quotes of **its own approved sales partner** (`updateForParty()`), also a
  partner that may not place orders.

**Accepting** a partner's quote is unchanged (who may: the partner's people when the store lets the company
place orders, and the partner's customer if it has a shop account - both convert the quote into a binding
order with the store). For the partner the button reads **Customer accepted - place the order**; any
conversion wins the deal.

## Where it shows

- **Partner area, quote page** - the deal panel under the status panel (stage bar, expected close, Won,
  Lost with reason, Reopen) and a *Your deal* cell in the status panel. The form is outside every
  `data-quote-part`, sent by `configbox/commerce2quotepage` (the page is put in place); while partner prices
  are changed but not applied, it waits.
- **Partner area, quotes list** - column *Your deal*, filters `filter_deal_status` and `filter_stage`
  (quotes tab only; `filter_status` stays the quote's status).
- **Back office, quote view** - *The partner's deal with its customer* in the sales partner card.
- **REST** - `deal` on the quote representation (filtered away for any viewer that is not the quote's
  partner or the store), list filters `dealStatus`, `dealStageId`, action `deal`.
- **Webhooks** - `quote.deal_stage_changed`, `quote.deal_won`, `quote.deal_lost`, `quote.deal_updated`;
  `resource` is the quote as its GET returns it, `changes` names `deal.status`, `deal.stageId`,
  `deal.stageKey`, `deal.probability`, `deal.expectedCloseDate`, `deal.lostReason`.
- Not in the buyer projections (`Commerce2QuoteService::projectQuote()`) nor in the storefront MCP tools.

## The `deal` object and its CRM mapping

| `deal.` | Meaning | Pipedrive Deal | Salesforce Opportunity |
|---|---|---|---|
| `status` | `open` / `won` / `lost` | `status` (open / won / lost) | `IsClosed` + `IsWon` (or a closed-won / closed-lost `StageName`) |
| `isWon` | status is won | `status = won` | `IsWon` |
| `isClosed` | status is won or lost | `status != open` | `IsClosed` |
| `stageId` | id of the stage (entity `deal-stage`) | `stage_id` (map once per stage) | - |
| `stageKey` | stable key, e.g. `negotiation` | map to `stage_id` | `StageName` (map key → picklist value) |
| `stageName` | title in the reader's language | stage name | - |
| `stagePosition` | 1 = first stage | `order_nr` of the stage | `SortOrder` of the stage |
| `probability` | 0..100 | `probability` | `Probability` |
| `value` | what the partner's customer pays, net: `partner_total_net`, else `total_net` | `value` | `Amount` |
| `currency` | ISO 4217, the quote's | `currency` | `CurrencyIsoCode` (multi-currency orgs) |
| `expectedCloseDate` | `YYYY-MM-DD` | `expected_close_date` | `CloseDate` (open) |
| `lostReason` | the partner's words | `lost_reason` | a custom `Loss_Reason__c` |
| `stageChangedAt` | ISO 8601 UTC | `stage_change_time` | `LastStageChangeDate` |
| `wonAt` | when won | `won_time` | `CloseDate` (won) |
| `lostAt` | when lost | `lost_time` | `CloseDate` (lost) |
| `closedAt` | when won or lost | `close_time` | `CloseDate` (closed) |

Identity: the quote's `id` / `number` is the deal's external id; `customer` (party) maps to the Pipedrive
organisation / Salesforce Account, `salesPartnerId` to the owner side (the partner is the seller).

A sync reads `GET /commerce/quotes?filter[salesPartnerId]=…&filter[updatedSince]=…` or listens to the four
webhooks, and writes back with `POST /commerce/quotes/{id}/deal` - the same rules, timestamps and webhooks
as the partner area.

## Sample data

`sampledata/definition.php` gives the Fjordholm demo partner quotes a `deal` (stage, status, close date
relative to the quote's creation, lost reason); `ConfigboxSampleDataHelper::seedDeals()` writes them straight
onto the quotes, also onto quotes of earlier runs, without webhooks, and is idempotent.

## Titles in a language without a language pack

The default stages are seeded with titles for the languages ConfigBox ships. In any other (en-US, de-AT)
`Commerce2DealService::pickTitle()` takes the same language of another region, then the store's default language,
then en-GB - where titles are read, so it holds for a language made active later. Migration 3.8.336 stored the
missing ones for the languages active then.

## Tests

`tests/specs/frontend/commerce2-partner-deal.spec.ts` (PDL-01..06), `tests/specs/api/quote-deal.spec.ts`
(API-DEAL-01..04), `tests/specs/backend/deal-stages.spec.ts` (DST-01..02).
