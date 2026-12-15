# `partnerwelcometexts` / `partnerapplicationfields`

The two composite inputs of the **Sales partners** group of Settings
(`ConfigboxModelConfig`). Both edit values of the Commerce settings store
(`ConfigboxCommerce2Settings`) - nothing of theirs is a column of the settings table.

**Storage kind:** `derived`

| Type | Edits | Request field | Record value |
|---|---|---|---|
| `partnerwelcometexts` | The welcome e-mail a new sales partner is sent, per active language | `<name>[<language tag>][subject]`, `<name>[<language tag>][body]` | `{ "<tag>": { "subject": "...", "body": "..." } }` |
| `partnerapplicationfields` | Whether the application form asks for each piece of company data | `<name>[<field>]` = `required` / `optional` / `hidden` | `{ "<field>": "<mode>" }` |

## Settings

Both take the shared settings only (`label`, `tooltip`, `appliesWhen`, `positionForm`, `platforms`,
`apiTitle`, `apiDescription`).

## How the write works

- `partnerwelcometexts` normalises line endings and trims, then writes
  `partner_welcome_subject_<tag>` and `partner_welcome_body_<tag>` - only the ones that changed. An
  empty value means "send the built-in text", which the form shows as the placeholder.
- `partnerapplicationfields` hands the modes to
  `ConfigboxCommerce2Partner::setApplicationFieldModes()`, and only when an effective mode
  changed. The field list and its sections come from
  `ConfigboxCommerce2Partner::getApplicationSections()`; the company name is always required and
  has no select.
- Neither writes while the store does not work with sales partners
  (`ConfigboxCommerce2SettingsFields::isDormantPartnerSetting()`): the form hides and empties the
  dependent fields then, and what was set before has to survive.

Styles: `assets/css/properties/partnersettings.css`. For the scalar settings of the same group,
which use the stock types, see
[`loadValue` and `storeValue`](../com_configbox_property_definition_settings.md#13-loadvalue-and-storevalue--a-value-that-lives-somewhere-else).
