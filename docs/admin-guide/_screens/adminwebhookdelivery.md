---
title: Delivery
article: settings/connect-webhooks.md
---

One delivery: the event, the idempotency key the receiver saw, the payload as it was sent, how
many attempts, what the receiver answered last, and when the next attempt is due. **Send this
delivery again** makes a new attempt now with the same payload and key, whatever the schedule
says - a retry by hand never pauses the webhook.
