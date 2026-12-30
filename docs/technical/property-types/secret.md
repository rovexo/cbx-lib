# `secret`

A write-only value: an API key, a client secret, a signing secret, a password. Once stored it is never
sent anywhere again: not to the form, not to the record API, not to a listing.

**Storage kind:** `column` · **Column:** `varchar(255)`, inherited from [`string`](string.md). Give it an
explicit `dataType` when the value is longer, and see `encrypted` below for how long a ciphertext gets.

Class `KenedoPropertySecret` (`src/Framework/Properties/Types/SecretProperty.php`) extends `KenedoPropertyString`.

```php
$propDefs['ai_api_key'] = array(
	'name' => 'ai_api_key',
	'label' => KText::_('Anthropic API key'),
	'type' => 'secret',
	'encrypted' => true,
	'apiTitle' => 'Anthropic API key',
	'apiDescription' => 'The Claude API key of the AI assistants. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one.',
);
```

## What the operator sees

| State | Form |
|---|---|
| Nothing stored | An empty password input. |
| Stored | "Stored - ends in ‧‧‧‧1234" with a lock icon, a **Replace** button and, where the field may be empty, **Remove**. The input is hidden and disabled, so an untouched form posts nothing for it. A value shorter than 12 characters shows "Stored" without an ending: four characters would give away too much of it. |
| Replace clicked | The input appears, empty. Typing a value replaces the stored one on save; leaving it empty keeps it. |
| Remove clicked | The field says it will be removed on save; the save stores an empty value. |
| New record with `showOnNew` | The value `initData()` put in (a generated secret) in clear, once, with "Copy it now - it is not shown again after saving." |

## How the write works

`getDataFromRequest()`:

1. Remove posted (`<name>__secret_clear=1`) and the field is removable: `''`.
2. An empty or missing value: `NULL`, meaning "keep what is stored". `KenedoDatabase::updateObject()`
   skips NULLs, and `store()` skips a NULL for a field that is stored externally or through callbacks
   (those paths would otherwise write the NULL).
3. Anything else: the new value, trimmed, encrypted when `encrypted` is set.

`check()` lets a required secret pass when the record already has one stored, so an untouched save of
a required field is not refused.

The entity API's update seeds the request with the stored record before applying the caller's fields.
That is why Remove is checked before the value: on a form save the field "arrives" as the stored value
even when the form did not post it.

## Where it never appears

- **The record API**: the type is always `apiSensitive` ([settings doc § 10](../com_configbox_property_definition_settings.md#10-apisensitive--a-secret-the-api-accepts-but-never-returns)),
  whatever the definition says. The read schema marks it `writeOnly`, the write schema keeps it
  writable, and `x-configbox-property-type` is `secret`.
- **The form markup**: `redactRecordForClient()` blanks it in the `data-record` attribute. Every form
  template serializes `KenedoView::getRecordForClient()`, which runs that redaction for every property,
  including views that override `prepareTemplateVarsForm()`.
- **Listings and text output**: `getOutputValueFromRecordData()` gives "Stored" or nothing.

The server-side record still carries the stored value (encrypted, if so declared). Code that needs the
plain value reads it there and decrypts with `ConfigboxSecretStore::decrypt()`, which passes plaintext
through unchanged.

## Settings

Everything [`string`](string.md) takes, plus:

| Setting | Effect |
|---|---|
| `encrypted` | `true`: stored encrypted with `ConfigboxSecretStore` (`enc:v1:` prefix). Set it only where **every** reader of the value decrypts. A plaintext value from before is read as it is and encrypted on its next save, so switching an existing field needs no migration. The ciphertext is much longer than the value (a 40-character key becomes about 120 characters), so check the column: a `varchar(64)` is too short. |
| `showOnNew` | `true`: a new record's form shows the value `initData()` put in, in clear, once. For a secret the store generates and the operator must copy to the other side (a webhook's signing secret). |
| `optionTags` `USE_TEXTAREA` | The replacement is typed into a textarea (extra request headers). |
| `removable` | Offer Remove. Default: when the field is not required. Set `false` where an empty value means something else, such as a webhook that generates a new secret when its secret is empty. |

## The same look for secrets inside a settings blob

Secrets that are not a property of their own use the same rendering through
`KenedoPropertySecret::renderSecretInput($id, $name, $state, $multiline, $removable)` (the service behind it:
`Framework\Properties\Forms\SecretInput`):

- the Commerce 2 payment providers' secret settings (`Commerce2ProviderSecrets::renderField()`;
  stored encrypted in the provider's settings JSON);
- the classic payment method and part source settings of type `secret` (`providersetting`; stored
  encrypted in the settings blob, as before);
- the legacy PSP connectors' secrets in their `settings.php`
  (`ConfigboxPaymentSecrets::renderConnectorSecretInput()`, since 3.8.200; the keys a connector
  declares in `<connector>_get_secret_setting_keys()`) - see
  [payment secrets](../com_configbox_payment_secrets.md).

`KenedoPropertySecret::getEnding($plain)` gives the "‧‧‧‧1234" ending, or `''` for a short value.

## Fields using it (2026-12-13)

| Field | `encrypted` | Notes |
|---|---|---|
| `config.ai_api_key` | yes | A `chatadvisor.json` override file is read in plain text, as before. |
| `config.maxmind_license_key` | yes | Since 3.8.740; a key entered before is encrypted once it is entered again. |
| `config.product_key` (licence key) | no | The licence check and the dashboard read it in plain text. |
| `webhook.secret` | yes | `showOnNew`; not removable (empty generates a new one). |
| `webhook.headers` | yes | `USE_TEXTAREA`. |
