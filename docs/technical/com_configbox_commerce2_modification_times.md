# Commerce 2: "last changed" times on quotes, orders and lines

Since 3.8.73 `updated_at` on `#__cbx_quote`, `#__cbx_quote_line`, `#__cbx_order` and `#__cbx_order_line`
says when the record last changed. It is meant for "what changed since" questions: the REST API,
syncs, webhooks. Quotes and orders have an index on it (`idx_quote_updated_at`, `idx_order_updated_at`).

## The rule

| What changed | What gets a fresh time |
|---|---|
| A line: quantity, price, the store's override, a partner's customer price, configuration, tax | that line **and** its quote/order (same second); the other lines keep theirs |
| The document: status, approval asked/decided, the store's approval, prices released, reference, cost centre, agent stamp, conversion, payment started/settled/failed, paid flag | the quote/order only |
| A line deleted (REST API, back office) | its quote/order |

Inserts (the freeze, the conversion, sample data, model stores) set `updated_at` together with
`created_at`. Everything after that goes through **`ConfigboxCommerceTouch`**
(`helpers/commercetouch.php`): `quote()`, `order()`, `quoteLine()`, `orderLine()`, `document()`,
`line()` - the old static names of `Sales\Commerce\ChangeTimes\DocumentChangeTimes` and
`ChildRecordChangeTimes` in `src/`, where the work is done. The line, line-config, tax-rate and payment models call `child()` from `afterStore()` and
`beforeChildDelete()` around `delete()`, so writes through the REST API and the back office are covered
without the caller knowing.

**A new write path to one of these tables must call the touch helper after its write.** Writes that
are conditional (`... WHERE status IN (...)`) touch only when `getAffectedRows()` says something
changed.

## Time zone

UTC, written by PHP (`KenedoTimeHelper::getFormattedOnly('now', 'datetime')`), the same as
`created_at`. Deliberately not `ON UPDATE CURRENT_TIMESTAMP`: MySQL writes its session time zone
(the server's local time on most hosts), and a column-level default would also move the times of
seeded sample data whenever a migration touched the rows.

## Not NULL?

The column stays NULLable. ConfigBox's own inserts all set it, but an insert from outside the
component (a host platform's order placer, a customization) that leaves it out would start failing
under strict SQL mode. 3.8.73 filled every NULL from `created_at`.

## In the APIs

| Where | Field |
|---|---|
| Storefront tools / runtime projection of a quote (`Commerce2QuoteService::projectQuote`, also in webhook payloads) | `updatedAt`; each line `updatedAt` |
| Projection of an order (`ConfigboxStorefrontCommerceHelper::projectOrder`) | `updatedAt`; each line `updatedAt` |
| `cbx_shop_list_quotes` | `updatedAt`, `approvalRequestedAt` (only while an approval waits, else null) |
| `cbx_shop_list_orders` | `updatedAt` |
| A quote's `approval` | `requestedAt` (unchanged) |
| A quote's/order's `storeApproval` | `requestedAt` (unchanged) |

All are `Y-m-d H:i:s` in UTC, like `createdAt` next to them.

## When an approval was requested

`ConfigboxCommerce2Mandate::describeRequest($requestedAt, $byName)` gives "Requested on 13.12.2026 14:05
by Nina Hofer" in the reader's date format (`KENEDO_DATEFORMAT_PHP_DATE_AND_TIME`) and time zone. Shown
on the quote page's approval notice (company approval and the store's approval of an agent's order),
the admin quote view, the approval e-mail to the approvers and the store's mail about an agent's
order; the approvals lists show it in their "Waiting since" column, the customer area's quote list as
the badge's tooltip. The approval e-mail gives each approver the time in their own zone, named after
it (see [Time zones](com_configbox_time_zones.md)).

Spec: `tests/specs/api/commerce2-modification-times.spec.ts`.
