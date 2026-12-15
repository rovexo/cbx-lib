# com_configbox — Payment secrets (what CBX does with PSP keys)

> **Scope:** the credentials of the classic payment methods (`psp_connectors/*`) and of the payment
> providers (`payments/providers/*`) - where they are stored, who reads them, what an order keeps, how
> they are rotated · **Since:** 3.8.200 (2026-12) · **Code:** `helpers/paymentsecrets.php`
> (`ConfigboxPaymentSecrets`), `payments/core/ConfigboxSecretStore.php`, `helpers/secretrotation.php`
> (`ConfigboxSecretRotation`), `helpers/updates/3.8.200.php`

## 1. The rule

A payment credential - an API secret key, a merchant password, a signing passphrase, a shared secret -
exists in **one place**: the payment method record (`#__configbox_payment_methods.params`), **encrypted**.
It is read **where it is used** (the payment page, the capture call, the payment notification) and
nowhere else. That is PCI DSS requirement 3 in spirit: keep as few copies as possible, protect each one,
and do not let the cardholder-data environment grow through copies nobody needs.

| Where a secret could end up | What CBX does |
|---|---|
| The payment method record | encrypted (`enc:v1:`, sodium secretbox, key derived from the site secret) |
| The order (`#__cbcheckout_order_payment_methods.params`) | **never** - stripped when the order freezes the methods it was offered; migration 3.8.200 stripped older orders |
| The payment option objects of the cart and checkout (`ConfigboxModelPayment::getAugmentedPaymentMethod`) | stripped (`params` and `settings`) |
| `$orderRecord->payment->params` | the frozen settings only; decrypted secrets are never put back on the order object, which is passed around and printed |
| The admin form's page source | never - a stored secret shows as "Stored - ends in ‧‧‧‧1234" with Replace / Remove; the field is empty; the serialized `data-record` is redacted |
| REST / MCP / webhooks | `params` is `apiSensitive`: accepted on writes, never returned; webhook payloads carry no method settings |
| Log files | never: `ConfigboxPaymentSecrets::redact()` for any log line that needs settings; the classic PayPal and MultiSafepay IPNs no longer log them |
| The browser console | never: the classic Stripe and Paymill bridges printed the card data (`console.log(params)`) until 3.8.200 |

**Commerce 2 providers** (`payment_providers/<key>/`, used by Commerce 2 orders and agent payments) keep
their settings as JSON in `#__cbx_payment_provider.settings`, not in a payment method record. A provider
names its secrets in `getSecretSettingKeys()` (the agent-only providers: fields marked `secret` in
`getFields()`); `Commerce2ProviderSecrets` stores them encrypted, the form shows "Stored - ends in
‧‧‧‧1234" with Replace, a blank submit keeps them, and `Commerce2PaymentService::settingsOf()` decrypts
them where they are used. The rest of this page is about the classic methods.

## 2. Which settings are secret

The **connector or provider declares it** - one declaration that the form, the writer, the order freeze,
the log redaction and the migration all read:

- A classic connector: `<connector>_get_secret_setting_keys()` in its `administration.php`, next to
  `<connector>_get_setting_keys()`. An empty array means "no credentials" (bank transfer, PayPal
  standard, Sage Pay, WorldPay - an account id or e-mail only).
- A payment provider: its config fields of type `secret`.

| Connector | Secret settings |
|---|---|
| authorizenet_sim | `transactionkey` |
| billsafe_invoice | `merchant_license_test`, `merchant_license_live`, `application_signature` |
| callbacktest | `shared_secret` |
| mpay24_classic | `password_test`, `password_production` |
| multisafepay_connect | `site_code_test`, `site_code_production` |
| paymill_api, stripe | `private_api_key_test`, `private_api_key_production` |
| postfinance | `sha_in_passphrase`, `sha_out_passphrase` |
| quickpay | `md5secret` |
| sofort_ueberweisung_classic | `sofortueberweisung_notification_password`, `sofortueberweisung_project_password` |
| vrpay_virtuell | `password` |
| wirecard_qpay | `secret_test`, `secret_production` |
| banktransfer, cashondelivery, paypal_wpstandard, sagepay_server, worldpay_bg | none |

Where no declaration can be read (the connector's folder is gone), `ConfigboxPaymentSecrets` falls back to
a name pattern (`secret`, `password`, `passphrase`, `licence`, `signature`, `token`, `private`, ...) - it
over-matches on purpose; such a row is never read for its secrets anyway. Provider methods written by an
older form carry `connector_name = '0'`; that counts as no connector (`isNoConnector()`).

## 3. Writing: one writer for both worlds

`KenedoPropertyPaymentmethodparams::getDataFromRequest()` builds the blob through
`ConfigboxProviderSettings::buildBlobFromFields()` for providers and connectors alike
(`ConfigboxPaymentSecrets::buildConnectorBlob()` turns a connector's setting keys into field declarations):

- declared secrets are encrypted; plaintext from before is encrypted on the next save;
- a blank secret keeps the stored one (from the record, never the request); `<key>__secret_clear=1`
  (the Remove button) empties it;
- stored secrets are only kept for the connector they were entered for - switching a method to another
  connector starts it without keys;
- a request that carries none of the connector's fields (REST, MCP, any partial update) keeps the stored
  blob as it is.

A connector's `settings.php` renders a secret with
`<?php echo ConfigboxPaymentSecrets::renderConnectorSecretInput($this, 'key');?>`; everything else reads
`$this->settings`, in which a secret is only a presence flag (`'1'` stored, `''` empty).

## 4. Reading: at payment time, from the live method

```php
// bridge.php (the payment page) - the view provides it
$key = $this->pspSettings->get('private_api_key_test', '');

// a capture task or anything else with an order
$settings = ConfigboxPaymentSecrets::getSettingsForOrder($orderRecord);

// the IPN controller hands the same to the connector's IPN class
$ipnObject->setPaymentOptionSettings(ConfigboxPaymentSecrets::getSettingsForOrder($orderRecord));

// one value
$secret = ConfigboxPaymentSecrets::get($methodId, 'shared_secret', '', 'callbacktest');
```

`getSettingsForOrder()` answers the order's **frozen** settings (mode, merchant id - what the order was
placed with) with the **live** method's secrets laid over them, decrypted. Consequences:

- **Rotating a PSP key on the method takes effect on the next action on any order**, old ones included -
  the next payment page, the next notification. There is no copy to forget.
- An order whose method was **deleted**, or now runs on **another connector**, gets no secrets: one PSP
  never receives another's key. Such an unpaid order cannot be charged online any more; the dashboard's
  setup checklist lists it (`unpayable-orders`, `ConfigboxPaymentSecrets::getUnpayableOrders()`), and the
  payment log says why.

Payment providers (`payments/providers/*`) always read the live method
(`ConfigboxPaymentRegistry::getSettingsForProvider()`); their part of the order copy is stripped too.

## 5. Migration 3.8.200

1. `encryptStoredMethodSecrets()` - declared secrets still in plain text on a method are encrypted.
2. `stripFrozenOrderSecrets()` - every order's frozen methods lose their secrets: per distinct blob
   (orders repeat the same few), compared byte for byte (`CAST(... AS BINARY)`), one UPDATE each, in one
   transaction. A stripped blob comes back unchanged, so a re-run changes nothing.

It logs the counts (`info`): methods encrypted, order rows stripped, connectors stripped by the name
pattern, unpaid orders whose method is gone.

## 6. The site secret and `configbox:secrets:rotate`

The encryption key is derived from the site secret (Joomla: `$secret` in configuration.php;
`ConfigboxSecretStore::getCurrentSecret()`), so a database dump alone does not open the credentials.
Change the secret and every stored credential reads as empty - decryption fails loudly in the log and
answers `''`. To carry them over:

```bash
CBX_OLD_SITE_SECRET='the old secret' php cli/joomla.php configbox:secrets:rotate --dry-run
CBX_OLD_SITE_SECRET='the old secret' php cli/joomla.php configbox:secrets:rotate
```

`ConfigboxSecretRotation::rotate()` scans every text column of the CBX tables for `enc:v1:` values
(also inside JSON, slashes escaped), checks that each opens with the old key or already with the current
one, and only then re-encrypts them in one transaction. See `com_configbox_cli_commands.md` §1.19f.
On Magento the same core runs as `bin/magento configbox:secrets:rotate`; the site secret there is the whole
`crypt/key` value, and `encryption:key:change` changes it by adding a line, so the old secret has to be
given with all its lines.

**What rotating the site secret also does.** `ConfigboxSecretStore::deriveKey()` gives two other features
keys of their own from the same secret: sign-in **backup codes** are stored as hashes made with one -
after a change they no longer match and people make new ones; **passkey user handles** are made with the
other - existing passkeys keep working (sign-in does not check the handle), new ones get another handle.

## 7. For connector authors

See the breaking-changes log entry of 2026-12-13 ("payment secrets off the orders"). In short: declare
your secrets in `<connector>_get_secret_setting_keys()`, render them with `renderConnectorSecretInput()`,
read them in `bridge.php` from `$this->pspSettings` and in an IPN class from `$this->settings` (the
controller now passes the live settings). Never log settings - use `ConfigboxPaymentSecrets::redact()`.

## 8. Tests

`tests/specs/frontend/payment-secrets.spec.ts` (PSEC-01 to PSEC-07): no card data in the browser console
on the classic Stripe bridge (and no bridge logs to the console at all); a full test-mode payment leaves
no credential on the order, in any CBX table or any log file; an old order is checked against the live
method's current key; migration 3.8.200 strips a legacy row and is re-run safe; rotation after a site
secret change; the classic form shows "Stored - ends in" and a blank save keeps the ciphertext; an
unpaid order of a deleted method is listed and cannot be paid.
