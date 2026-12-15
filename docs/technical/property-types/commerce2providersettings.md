# `commerce2providersettings`

Per-provider settings for the Commerce 2 payment providers — the modern equivalent of
[`paymentmethodparams`](paymentmethodparams.md).

**Storage kind:** `column` · **Column:** `varchar(255)` inherited — give it an explicit `dataType`

Use this for any new payment provider work. It stores JSON rather than the legacy `key="value"`
lines, and it resolves the provider through the Commerce 2 registry.

## Settings

Takes the shared settings only. The rendered form section comes from the selected provider: the
template loads that provider's own `settings.php` partial, so Stripe shows its API keys and a bank
transfer provider shows account details.

## How the write works

`getDataFromRequest()`:

1. Does nothing unless `$data->provider_key` is set — so before the provider is chosen and saved,
   there is nothing to render and nothing to store.
2. Resolves the provider through `Commerce2PaymentProviderRegistry::getProvider()`, and does nothing
   if it does not resolve.
3. Harvests **only the keys the provider declares** in `getSettingKeys()` from the request, so a
   crafted POST cannot inject arbitrary settings.
4. Stores them as JSON (`JSON_UNESCAPED_SLASHES`) in `cbx_payment_provider.settings`.

Because steps 1 and 2 return silently, a save that arrives without a resolvable `provider_key` leaves
the existing settings untouched rather than clearing them. That is the desired behaviour for partial
updates, but it also means a typo'd provider key is a silent no-op.

A provider must be saved first, so `provider_key` is set, before its specific settings appear — the
same UX as the legacy connector params.

## Notes

It belongs to the Commerce 2 tables (`#__cbx_payment_provider` and friends), which were designed
together and consistently allow NULL for optional links and settings.

As with `paymentmethodparams`, the contents are dynamic, so generated artifacts describe the column
rather than what is in it. An API caller cannot learn the keys from the schema; it must ask the
provider.

The type declares no `getDefaultDataType()`, so it inherits `varchar(255)` — too narrow for a JSON
settings blob. Declare `'dataType' => 'text'`.

@see paymentmethodparams.md
@see json.md — the general-purpose JSON column type
@see ../com_configbox_payments.md — the payment subsystem and its provider contract
