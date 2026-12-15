---
title: Webhook
article: settings/connect-webhooks.md
---

One receiving system: where the events go, how they are signed, which events, and every delivery
so far.

- **Signing secret** — what the receiver verifies deliveries with (HMAC-SHA256 over the
  timestamp and the body). Generated for a new webhook; paste it into the receiver. Empty on
  save keeps the stored one.
- **Events** — one box per event, grouped; each says what it carries.
- **Include the order's materials** — order events carry the frozen materials list of the
  order, the document the ERP hand-over sends.
- **Delivery** — *At once* while the event happens (the store waits a few seconds at most);
  *Queued* for the next delivery pass.
- **Extra headers** — one `Name: value` per line, for a receiver that wants an API key of its
  own. The signature headers are always sent.
- **Verify the receiver's certificate** — off only for a receiver on your own network with a
  self-signed certificate.
- **Send the test event** — a `webhook.test` event with a real signature; the form says what
  came back.
- **Deliveries** — newest first, with attempts, the receiver's answer and the next attempt; open
  one to see the payload and send it again.
