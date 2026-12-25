---
title: Payment Providers
article: commerce/set-up-payment-methods.md
---

The Commerce 2 registry of payment connectors — the integrations available to payment methods,
and the credentials each one needs. The list is in **Settings**, section **Payment Methods**,
below the payment methods, and is shown only while Commerce is switched on.

- **Provider** — which integration this entry configures.
- **Title** — the name customers see when they choose how to pay, and the name in the back office.
- **Published** — whether it can be used at all.
- **Test mode** — run against the provider's sandbox instead of live.
- **Settings** — the provider's own credentials and options.

Configure a provider here once, then reference it from the payment methods customers see at
checkout. Always complete a full round trip in test mode before going live.

Step-by-step guides: [Stripe](../commerce/set-up-stripe.md), [PayPal](../commerce/set-up-paypal.md),
[Klarna](../commerce/set-up-klarna.md), [Mollie](../commerce/set-up-mollie.md), [Apple Pay](../commerce/set-up-apple-pay.md),
[PostFinance Checkout](../commerce/set-up-postfinance-checkout.md), [Redsys](../commerce/set-up-redsys.md) and
[Nexi Checkout](../commerce/set-up-nexi-checkout.md).
