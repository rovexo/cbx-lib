---
title: Webhooks
article: settings/connect-webhooks.md
---

The URLs the store tells what happened - an order placed or paid, a customer registered, a
product saved - as signed JSON, retried until they answer. One row per receiving system.

- **Title** — the system on the other end, in your words.
- **URL** — where the events are POSTed.
- **Events** — the event keys this webhook receives; the filter finds every webhook that has one.
- **Active** — an inactive webhook gets nothing. A webhook that failed ten deliveries in a row
  switched itself off; switch it back on once the receiver is fixed.
- **Last delivery / Last outcome / Failures in a row** — the bookkeeping of the newest delivery.
