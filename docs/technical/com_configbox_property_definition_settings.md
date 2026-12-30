# Property definition settings — storage, validation and the keys that govern them

A property definition is the array a model's `getPropertyDefinitions()` returns per field. It drives
the admin form, the list view, the SQL a read builds, and — since the storage vocabulary was added —
what the column is and what the generated types say about it.

This documents the **storage** keys and the ones they are confused with. For the form and list keys
(`positionForm`, `positionList`, `listCellWidth`, `listHideBelow`, `canSortBy`, `addSearchBox`, `addDropdownFilter`,
`makeEditLink`, `tooltip`, `invisible`, `appliesWhen`) see `com_configbox_kenedo_model.md`.

---

## 1. The three storage questions

Every property answers three questions. Two have per-definition overrides; one does not.

| Question | Answered by | Overridable per property? |
|---|---|---|
| Is this a column at all? | `KenedoProperty::getStorageKind()` | **No** — it is a fact about the type. One exception: `loadValue` / `storeValue` (§13) |
| What column type? | `getDefaultDataType()`, overridden by `'dataType'` | Yes |
| Can it be NULL? | `getDefaultNullable()`, overridden by `'nullable'` | Yes |

### `getStorageKind()` — `column` | `derived` | `layout`

- **`column`** — a real column of the model's own table. The default.
- **`derived`** — appears on records but is not a column here: `translatable` (lives in
  `#__cbx_strings` (old name `#__configbox_strings`)), `multiselect` and `childentries` (their own tables), `taxclassrates` - and any property that declares `loadValue` or `storeValue`
  (§13), whatever its type.
- **`layout`** — form chrome that never reaches a record: `groupstart`, `groupend`, `note`. These
  appear in **no** generated artifact.

A form either has no groups at all, or puts **every** visible field in one. A loose field next to
groups starts further left than the grouped fields, so give a leading loose run its own group
("General", opened, `toggle` on) whose `positionForm` range covers exactly those fields.
Positions are group-scoped: the range must not overlap another group's.

It is deliberately not overridable per definition. Where a property's value lives is a property of
the *type*, not of one field's configuration — a `groupstart` is never a column, whatever a
definition says. The one way a definition moves a value out of the table is `loadValue` /
`storeValue` (§13), and that always makes it `derived`.

---

## 2. `dataType`

The column type in MySQL syntax, so it can drive DDL directly: `'varchar(100)'`,
`'decimal(20,4) unsigned'`, `'int unsigned'`, `'text'`.

Set it **only where the type's default is wrong**:

```php
$propDefs['default_tax_rate'] = array(
    'name'     => 'default_tax_rate',
    'type'     => 'number',
    'dataType' => 'decimal(4,2) unsigned',   // narrower than the type's decimal(20,4)
);
```

Defaults in force:

| Property type | Column |
|---|---|
| base `KenedoProperty`, `string` | `varchar(255)` |
| `dropdown`, `radio` | `varchar(50)` — a choice key is a short token |
| `pseudojoin` | `varchar(100)` — a template folder or connector name |
| `boolean`, `published` | `varchar(1)` |
| `id`, `join`, `calculation`, `countyselect`, `stateselect`, `ordering` | `int unsigned` |
| `number` (`integer` variant) | `int` |
| `number` (decimal / money / percent) | `decimal(20,4)` |
| `datetime` | `datetime` |
| `json`, `rule`, `groupPrice`, `calculationOverride` | `text` |

### Two rules that are not obvious

**255, not wider.** utf8mb4 charges 4 bytes per character, so `varchar(1000)` costs 4000 bytes of
MySQL's 65535-byte row limit. The wide tables exhaust it long before every column is converted —
`#__cbx_questions` (old name `#__configbox_questions`) alone would need ~132000. This was tried; it fails with "Row size too
large".

**Signedness is not derived from `signed`.** The `signed` key on a `number` governs *form
validation*. Most money columns here are deliberately signed, because discounts, price overrides and
import adjustments go negative. Deriving `unsigned` from that flag mistyped 33 money columns. A
column that really is unsigned says so in its `dataType`.

---

## 3. `nullable`

Whether the column accepts NULL. Default: `false`, except that a definition declaring
`'default' => null` is treated as nullable without needing the key.

```php
'nullable' => true,     // "not set" is a real state for this field
```

### `nullable` is not `required`

They are asked by different parts of the system and answer different questions:

| Key | Governs | Enforced by |
|---|---|---|
| `required` | may the **form** be submitted with this empty? | `check()`, at validation time |
| `nullable` | may the **column** hold NULL? | the database |

A field can be optional in the form and still `NOT NULL` in the database, storing `''`.
`tax-class.id_external` is exactly that. Setting `required` does not make a column NOT NULL, and
making a column NOT NULL does not make a form field required.

### When NULL is the right answer

Prefer nullable where "absent" is a real state and a sentinel would lie:

- an optional foreign key — `0` points at no row while *looking* like it points somewhere
- an override — NULL means "no override"; `0` means "overridden to zero", a different statement
- an optional date — NULL beats a zero date

Prefer NOT NULL with a default for flags and positions: a boolean is on or off, an unsorted row is
position `0`. Those are never genuinely unknown.

**A foreign key with `ON DELETE SET NULL` cannot be NOT NULL.** That is a constraint, not a
preference — the database will write NULL into it.

`nullable` is the column and the storing policy. Whether a **read** can serve NULL is a separate
question with more answers (a side table, a translatable, old rows) - `readNullable`, §17.

---

## 4. `unique` and `copySuffix` (string type)

```php
'unique'     => true,                                   // the column carries a UNIQUE index
'copySuffix' => true,                                   // "Autumn Sale" -> "Autumn Sale (1)"
'copySuffix' => function($value, $attempt) { … },       // or your own
```

`unique` makes saving a duplicate a **validation refusal** with a message naming the field, instead
of a raw `Duplicate entry 'EUR' for key 'code'` from the database.

Copying a record with a unique value is then **refused unless** `copySuffix` says how to make the
copy distinct. Refusing is often correct: a currency code is ISO 4217 and `EUR (1)` is not a
currency. Candidates are checked against the table and fitted to `maxLength` by shortening the
*original*, never the suffix — the suffix is the part doing the work.

---

## 5. `maxLength` (was `size`)

`size` meant two unrelated things depending on type: a kilobyte ceiling on a `file` upload, and a
`maxlength` on a text input. It is now `maxFileSizeKb` or `maxLength`. A shim routes an old `size`
by type, so existing customizations keep working — but the shim is the only thing standing between
you and a silently wrong reading.

---

## 6. `default`

The value a new record gets, and — since it is now carried through — the column default in generated
DDL. `'default' => null` additionally marks the property nullable (§3).

Give every boolean a default. Two shipped without one, which is how they ended up as nullable
columns holding neither `'0'` nor `'1'`.

---

## 7. Custom property types must declare their storage

### What this is about

Every property type answers "what column am I?" — and it answers it **in the type's PHP class**, not
in the definition. `KenedoPropertyString` says `varchar(255)`; `KenedoPropertyBoolean` says
`varchar(1)`. A definition's `dataType` only overrides that answer for one field.

If you write your own property type and override neither `getStorageKind()` nor
`getDefaultDataType()`, your type inherits the answer at the bottom of the hierarchy: **"I am a real
column, and I am `varchar(255)`."**

Nothing goes wrong immediately — that is the problem. Your type keeps working, the form renders, the
value stores. What is wrong is everything *describing* it:

- the generated JSON schema and record class say your field is a `varchar(255)` column
- `--schema-drift` compares your field against a `varchar(255)` and reports whatever it finds
- any future DDL generation would create the wrong column

If your type actually stores JSON in a `TEXT` column, or a set of rows in its own table, or nothing
at all (form chrome), then every one of those is wrong — and silently, because inheriting a default
is indistinguishable from choosing it.

### What to do

```php
class KenedoPropertySitecolour extends KenedoProperty {

    public function getStorageKind()      { return 'column'; }   // or 'derived' / 'layout'
    public function getDefaultDataType()  { return 'char(7)'; }  // #rrggbb
    public function getDefaultNullable()  { return true; }       // optional
}
```

**Extending a stock type counts as declaring.** `extends KenedoPropertyString` inherits
`varchar(255)` from a class that *chose* it — that is a real answer, not a fallback. Only a type
extending `KenedoProperty` directly and overriding neither method is reported.

### How you find out

`configbox:generate-types` names them:

```
tax-class   id_external   type "sitecolour" (KenedoPropertySitecolour)
[WARNING] 1 propert(ies) use a custom type that does not declare getStorageKind() or
          getDefaultDataType(), so their generated column type is the inherited default
          (varchar(255)) rather than anything the type actually chose.
```

Advisory, not fatal — a wrong column type in a generated artifact is worth knowing about, but not a
reason to refuse to generate the other 500 properties.

---

## 8. Checking your definitions against the database

```bash
php cli/joomla.php configbox:generate-types --schema-drift
```

Lists every column-backed property whose declared `dataType` or `nullable` disagrees with the live
table, with model, property, property type, table, column and both types.

### The definitions are the source of truth

This is the part worth being unambiguous about, because the tool reads the database and it would be
natural to assume the database wins.

**It does not.** The property definitions describe what the schema *should* be; the database is
merely what it currently *is*. The long-term goal is that the definitions can generate tables and
columns, and that is only meaningful if they are authoritative.

So a drift row is a question — *which side is wrong?* — and it is answered case by case:

- **the definition is wrong** → fix the definition (add or correct `dataType` / `nullable`). This is
  the common case, and it is how the initial 534 rows were mostly resolved.
- **the column is wrong** → fix the column, in a migration. Update `3.6.5` did this for 187 columns
  whose type was an accident of history rather than a decision.

`--schema-drift` never writes. It does not "fix" a definition from the database and it does not
alter a column — it only tells you the two disagree. Deciding which one moves is yours.

A column that allows NULL while the definition keeps `nullable` off on purpose (the NOT NULL storing
policy - an absent value is stored as `''`) is no drift once the definition says `'readNullable' =>
true` (§17): its NULLs are then described, and the row disappears from the report.

### It should read zero

Once resolved, drift is a **regression guard**. A non-zero reading means a definition and its column
have parted company since — someone changed a column without the definition, or a definition without
a migration. Either way something is now describing storage that does not exist as described.

@see com_configbox_property_types.md — the per-type reference: which `type` to choose, the settings
     every type accepts, the three storage kinds, and `storeExternally` (§3). One article per type
     under [`property-types/`](property-types/)
@see com_configbox_type_generation.md — what the definitions generate
@see ../customization/com_configbox_custom_properties.md — declaring storage for a type of your own (§7 here)
@see com_configbox_migrations.md — delivering the column a definition describes

---

## 9. `apiTitle` and `apiDescription` — wording for a developer, not an operator

`label` and `tooltip` are written for a store operator standing in front of a form. `apiTitle` and
`apiDescription` are the same field explained to somebody reading a schema. Both are optional and
both fall back, so a definition whose admin wording already reads correctly to a developer needs
neither.

```php
$propDefs['show_in_overview'] = array(
    'name' => 'show_in_overview',
    'type' => 'boolean',
    'label' => KText::_('Show in Overview'),
    'tooltip' => KText::_('Choose yes to show the question in configuration overview pages.'),
    'apiTitle' => 'Show in summaries',
    'apiDescription' => 'Whether this question appears in cart lines, quotes and order '
        .'confirmations. GET /cart/getCart returns only the questions with this set - read '
        .'getConfiguration for the complete configuration.',
);
```

### Why two sets of words

The two audiences differ in what they can see. An operator has the form in front of them, so
"Choose yes to show the question in configuration overview pages" is complete: *which* question is
obvious, and "overview pages" is a screen they know. A developer has a field name in a JSON schema.
They cannot see which question, they have never seen an overview page, and what they actually need
to know is which endpoint changes behaviour as a result.

Measured across the component before this pair existed: of 612 write fields, **382 carried no prose
at all**, 119 used deictic language (`this`, `here`, `the following`), 82 addressed the reader as
"you", and 30 were phrased as questions. That is good form-writing and poor schema-writing.

### The names

`apiTitle` and `apiDescription` are named after the two members OpenAPI and JSON Schema use for
exactly this — `title` for the short human name, `description` for the prose — so the mapping out is
one to one. `ConfigboxTypeGenerator` reads them through `KenedoProperty::getApiTitle()` and
`getApiDescription()`; nothing else should read them directly.

### How to write them

**Title** — a noun phrase. No question marks, no verbs in the imperative, no "Do you want to…".
`Input type`, not `How do you want to display the question?`.

**Description** — one to four sentences, in this order as far as they apply:

1. **What it holds**, in terms of the record, not the screen.
2. **The valid values**, named, when the set is closed. `` `integer`, `decimal`, or an empty value ``
   beats "you can restrict what is entered".
3. **What it affects** — the other field, the endpoint, or the behaviour that changes.
4. **The gotcha**, if there is one. This is the part that is worth the most and is almost never in
   the tooltip.

Rules that follow from having no screen:

- **No deixis.** Not "this question" or "the setting below" — name the field.
- **No second person.** Not "you can set…" but "sets…".
- **Name related fields in backticks**, so a reader can navigate: `` only used when `prefill_on_init`
  is set ``.
- **Say what it does NOT do** where the name over-promises. `unit` is display only: it does not
  convert or validate anything.
- **Prefer the API's vocabulary.** "Configuration" rather than "the customer's choices"; endpoint
  names rather than screen names.

### What NOT to give API text

Don't paraphrase a tooltip that is already correct for both audiences — the fallback exists so that
the same sentence is not maintained twice.

Five structural names are handled centrally by `KenedoProperty::getStructuralApiDescription()` — `id`,
`ordering`, `published`, `created_at`, `updated_at` — because their meaning is fixed by the framework
rather than by the entity. That list is deliberately tiny: guessing a field's meaning from its name is
how documentation starts lying, so names like `title` and `name`, which mean different things on a
product and a tax class, are excluded on purpose and need explicit text.

### Checking coverage

The API description is generated, so drift shows up as a blank in the schema rather than as an error.
`specs/api/api-description.spec.ts` asserts that **every** field in both generated schemas carries a
description, which is what stops a newly added property from silently arriving undocumented.

## 10. `apiSensitive` — a secret the API accepts but never returns

```php
'apiSensitive' => true,
```

For a field that holds a credential: the store's licence key (`config.product_key`), the AI
providers' API keys (`config.ai_api_key`, `config.ai_key_*`), a payment provider's settings JSON (`paymentprovider.settings`).
Declaring it changes three things, all derived from the one key:

- **Every API read strips the field** — single reads, lists, HTTP and MCP alike. The strip lives in
  the shared projection (`ConfigboxApiRecord::project()` and the listing path), so no surface can
  disagree. A key that may store a secret cannot read it back.
- **The generated read schema marks it `writeOnly: true`** — the JSON Schema member that means
  exactly this — and drops it from `required`, so a real response still validates.
- **The write schema keeps it writable** and says in prose that the value will never come back for
  confirmation.

The field stays on the **server-side record** untouched: `getRecord()` returns it, the engine and
the admin form read it as before. This is an API-surface concept, not encryption at rest.

Read through `KenedoProperty::isApiSensitive()`; nothing else should read the key directly.

For the form side too (a stored value shown only as "Stored - ends in ‧‧‧‧1234" with Replace, an
empty submit keeping it, optional encryption at rest), use the [`secret`](property-types/secret.md)
type: it is always `apiSensitive`.

## 11. `platforms` — a property that only *applies* on some platforms

```php
'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
```

Says where the property applies. **Absent means everywhere** — the overwhelmingly common case.

The core names what the host has to be, never the host: a host that is new to CBX needs no change in a
model. The constants of `Rovexo\CbxCore\Framework\Platform\OnlyWhere`:

| Constant | The field applies |
|---|---|
| `CBX_SHOWS_PRODUCTS` | not where the host has the product pages, their lists and prices (Magento) |
| `CBX_HAS_CHECKOUT` | not where the host has the checkout, the orders and the invoices (Magento) |
| `CBX_SETS_PRICES` | not where the host has the currencies and the taxes of prices (Magento) |
| `HOST_HAS_CHECKOUT` | where the host has the checkout and the orders (Magento) |
| `HOST_HAS_ACCOUNTS` | where the host has accounts people sign in to |
| `HOST_HAS_SIGN_IN_PAGE` | where the host has a sign-in page of its own for customers (not Laravel and Symfony) |
| `HOST_HAS_GROUPS` | where CBX puts accounts into groups of the website (Joomla, WordPress) |
| `HOST_HAS_ACCOUNT_GROUPS` | where a customer group stands for a group of the host (Joomla, Magento) |
| `HOST_KEEPS_PAGES` | where the host keeps a page for each product and list (WordPress) |
| `HOST_ROUTES_ENDPOINTS` | where the host passes addresses under `/cbx-api/` on |
| `SHOP_ADDRESS_IS_ASKED` | where the owner has to say the shop's address (Joomla) |
| `LANGUAGES_ARE_ASKED` | where the shop's languages are chosen in CBX (not on WordPress) |

**In a store's own field** a constant works as well. So does a list of names, for a store that means certain
systems: `'platforms' => array('joomla', 'wordpress')`. A store that needs another answer replaces
`OnlyWhere` (`src/Framework/Platform/OnlyWhere.php` in the customization folder) and answers in `decide()`.

**It does not decide whether the property exists.** Every property exists on every host: stored,
readable, writable, one schema, one set of migrations. What the key governs is **presentation**,
through two accessors and nothing else:

- `KenedoProperty::isVisible()` is false where it does not apply, so there is no form field and no
  list column;
- `KenedoProperty::isRequired()` is false with it — load-bearing, because a hidden field that still
  demanded a value would refuse a save nobody could satisfy.

Both go through `KenedoProperty::appliesToThisPlatform()`; nothing else should read the key.

**This replaces the per-model `if (KenedoPlatform::getName() == 'magento2') { … }` branches** that
used to sit inside `getPropertyDefinitions()` — declare the scope instead of branching on it. The
`appliesWhen` processor needs no special case: a platform-hidden field carries the same
`invisible-field` class as an `invisible` one, and `kenedo.js` skips invisible fields outright, so a
satisfied `appliesWhen` can never un-hide it.

**It used to be a filter** in `KenedoModel::getProperties()`, and removing that was the point. While
the runtime property set differed per host, the entity API's writable set, the generated schemas and
`cbx_describe_entity` disagreed with each other — describe advertised `baseprice` on Magento and the
create then refused it. One shape everywhere is what keeps those surfaces honest.

Type generation reads definitions rather than the runtime set (`getPropertiesForAllPlatforms()`), so
the **committed artifacts describe every platform at once** and mark the exceptions: read and write
schemas both carry `x-configbox-only-where` (`x-configbox-platforms` for a list of names) plus a sentence of
prose, and the PHP record stubs note it in the field docblock.

## 12. `defaultElsewhere` and `platformDefaults` — a different starting value where a field does not apply

```php
'platforms'        => OnlyWhere::CBX_SHOWS_PRODUCTS,
'defaultElsewhere' => 0,
```

The companion to `platforms`: where the property does not apply, a **new record starts with this instead of
the declared `default`**. A store that names hosts writes `'platformDefaults' => array('magento2' => 0)`; for
a host in that map it comes first. It exists because the old per-platform if-blocks did two things at once —
`['invisible'] = true` **and** `['default'] = 0` — and only the first has a presentational meaning.
`product.page_nav_block_on_missing_selections`, for instance, declares `'default' => 2` ("use the global setting")
but must start **off** on Magento, where the product form does not offer it.

**It changes the value a fresh record is born with, and nothing else.** The column, its DB-level
default and every existing row are identical on every platform, because the schema is one set of
migrations for all of them.

Resolved inside `KenedoProperty::getPropertyDefinition('default')`, so every caller that builds a
blank record — `initData()`, `setDeclaredDefault()`, the strict-mode INSERT fill, the entity API and
the test-automation seeders — gets the right answer without each having to know the key exists.
Code that wants the platform-neutral declaration (type generation, API examples) reads
`$definition['default']` from the array directly and is unaffected; the artifacts therefore keep
showing the declared `default` and add `x-configbox-default-elsewhere` (or `x-configbox-platform-defaults`)
beside it.

Only meaningful on hosts where the property is hidden — if a field is visible and editable, give it
one `default` and let the admin change it.

## 13. `loadValue` and `storeValue` — a value that lives somewhere else

```php
$propDefs['quote_validity_days'] = array(
    'name' => 'quote_validity_days', 'type' => 'number', 'numberType' => 'integer',
    'label' => KText::_('COMMERCE2_QUOTE_SETTING_VALIDITY_LABEL', 'A quote is valid for'),
    'loadValue'  => array('ConfigboxCommerce2SettingsFields', 'load'),
    'storeValue' => array('ConfigboxCommerce2SettingsFields', 'store'),
    ...
);
```

Two callables that let a field of **any type** read and write its value somewhere other than the
model's table - a key/value store, another table, a file - while it still renders, validates and
shows in the form like any other field of its type. They exist so a setting keeps **one** source of
truth: the store its readers already use, edited from the form everybody looks in.

| Key | Signature | Called |
|---|---|---|
| `loadValue` | `callable(KenedoProperty $property, object $record): mixed` | Whenever a record is loaded (`getRecord()` / `getRecords()`); the return value becomes `$record->{name}` |
| `storeValue` | `callable(mixed $value, KenedoProperty $property, object $data): void` | When the record is stored, after validation, with the value from the request or the API |

What declaring either one changes - `KenedoProperty::usesValueCallbacks()` is the test:

- `getStorageKind()` answers **`derived`**: no column is expected, `configbox:schema:check` does not
  ask for one, and the generated read shape still carries the key.
- The property contributes nothing to the SELECT and nothing to the base-table INSERT/UPDATE
  (`getSelectsForGetRecord()` and `getDataKeysForBaseTable()` are empty), and it cannot be filtered
  or sorted on.
- `store()` calls `storeValue` and takes the key out of the data. **A value of `NULL` means "not
  sent"** and the callable is not called - a partial API write or a field that is not part of the
  form leaves the stored value alone.

Rules for the callables:

- Use a **static method array**, not a closure: property definitions are built on every bootstrap,
  and one handler class per store (`ConfigboxCommerce2SettingsFields` is the example) keeps the
  mapping in one place - it switches on `$property->propertyName`.
- `loadValue` must be **cheap**. `ConfigboxModelConfig::getRecord()` runs on every request, so read
  through the store's own cached accessor, never a query per field.
- `storeValue` should **write only on a change**, so that saving an untouched form changes nothing,
  and should throw `KenedoValidationException::forProperty()` for a value it refuses - the form
  then marks the field like any other validation error.
- Mind `appliesWhen`: a form **empties a field it hides** and fills a field it shows with its
  `default`. A dependent setting that must survive its switch being off has to ignore the write
  while the switch is off (`ConfigboxCommerce2SettingsFields::isDormantPartnerSetting()`), and
  should declare no `default`.

A composite input - several request fields behind one property - is a property type of its own
that overrides `getDataFromRequest()`; it can still declare the two keys, or do its own reading and
writing as [`partnerwelcometexts` and `partnerapplicationfields`](property-types/partner-settings.md) do.


## 14. `inheritedValue` — say what applies while the field leaves it to a level above

```php
$propDefs['partner_commission_percent']['inheritedValue'] = array('ConfigboxInheritedValues', 'partnerRate');
$propDefs['partner_commission_percent']['inheritLevel'] = 'product';   // read by that callable
$propDefs['partner_commission_percent']['inheritRate'] = 'commission';
```

For a field that can be left empty (or set to "use the store setting") so that a level above it
decides - the store, a customer group, a parent record. The form then says **what applies instead,
with the figure in effect now**, so nobody has to open Settings to find out.

| Key | Signature | Called |
|---|---|---|
| `inheritedValue` | `callable(object $record, KenedoProperty $property): array` | Once per record when the form renders (`KenedoProperty::getInheritedValue()`) |

The callable answers with any of these keys:

| Key | Shown as |
|---|---|
| `placeholder` | the empty text or number input's placeholder (`tmpl/string.php`) - the figure that applies, without unit |
| `hint` | a `.form-text.property-inherited-hint` line under the field, on every form renderer (`getInheritedHintHtml()`, used by `getPropertyFormOutput()` and `tmpl/default-form.php`, the locked-field case included) |
| `tooltip` | text added to the field's tooltip - typically the order in which the levels count |
| `choice` + `choiceLabel` | (dropdowns) the label of the choice that means "use the level above" is replaced - *Use the store setting (Yes)* (`tmpl/dropdown.php`) |

Rules:

- **Compute with the feature's own code.** The answer must come from the function that later
  decides - `Commerce2CommissionService::resolveRates($partner, $productId, $below)` for the
  commission, with `$below` leaving out the field's own level and the more specific ones. A hint that
  re-implements the rule will drift from it.
- It is **render-time only**: nothing of it reaches the definition's `tooltip`, so `apiDescription`,
  the generated types and the schemas do not change with the store's figures.
- The handler class for CBX is `ConfigboxInheritedValues` (`helpers/inheritedvalues.php`); add new
  cases there rather than a callable per model. The list of what cascades, level by level, is the
  admin guide page `docs/admin-guide/commerce/which-setting-applies.md`.
- The hint describes the **stored** record. A choice changed on the form but not yet saved can change
  what applies; the hint follows on the next load.

---

## 15. `customerForms` and `messageMissing` — a store's own field in the customer form

For a field added to the customer (`model_property_customization/customers.php`). `customerForms` names the forms
that have it: a list of `checkout`, `quotation`, `saveorder`, `profile`, or `true` for all four. A form that does not have
the field cannot change it: a value posted with it is dropped and the stored one stays. `false` closes the field to
customers (a credit note, a customer class); the staff have it in the customer record. Without the key the field is in
no form, but a posted value is taken, for stores whose own template has the field. `messageMissing` is what the form says when a `required` field is empty. Where and how the field
shows: `../customization/storefront/classic-checkout.md`, "Your own fields in the form".

---

## 16. `askInReviewForm` and `showInReview` — a store's field in the product reviews

Read on the model `reviews` only. `'askInReviewForm' => true` makes the storefront's review form ask for the field,
`'showInReview' => true` prints it with each review. Both are off unless set, because the form is open to anybody:
`../customization/storefront/product-page.md`, *Customize the reviews*.

---

## 17. `readNullable`, `readType`, `openChoices` — what a read serves, where the definition alone does not say

Three keys that change **the description only** - the read schema (`generated/schemas/read`, `.../list`),
the record stubs, the TypeScript types and the OpenAPI document. Nothing about storing, validating or
the values on the wire changes with them.

### `readNullable`

```php
'readNullable' => true,   // the column allows NULL and old rows hold it; storing stays NOT NULL-style
```

`KenedoProperty::getReadNullable()` decides whether a read can hand the field over as NULL, and the
schemas say `["string", "null"]` (`string | null`, `?string`) where it can. Without the key it is true
when:

- the field is `nullable` (§3),
- the field is `storeExternally`: the value comes from a side table by LEFT JOIN, so every record
  without a side row (the ones the field does not apply to, the ones older than the field) reads NULL,
- the field is a **translatable** that is optional, or required only where its `appliesWhen` holds or
  on some platforms: its plain key is NULL when there is no text in the requested language. (The
  `<field>_<languageTag>` keys are `''` when empty, never NULL.)

Declare `'readNullable' => true` for a column that allows NULL while `nullable` stays off - the column
holds NULLs from before, but a new or cleared value is still stored as `''`. `--schema-drift` (§8)
lists every such column that is not declared yet. `'readNullable' => false` claims the opposite and
should be rare.

### `readType`

For a field with `loadValue` (§13): the JSON type the callable answers in, when it is not the one its
type suggests. A `number` field's value is described as a number; `customer_webhooks_max` hands it
over as a string (`"5"`) and says `'readType' => 'string'`. One of `string`, `integer`, `number`.
A boolean whose callable answers `0`/`1` as an int (tax class `tax2_enabled`) says `'readType' => 'integer'`.
The read schema, the PHP record stubs and the TypeScript types all follow it.

### `openChoices`

```php
'openChoices' => true,   // chat-event.event_type: the choices are the advisor's; other parts write more
```

For a `dropdown` or `radio` whose `choices` are what the form offers but not every value a record can
hold. The read schema then lists them under `x-configbox-known-values` instead of an `enum`, so a
client does not refuse a record with another value. Writes are not affected.

### What the generator does without any key

- **Choices arrive in the column's type.** A choice field on a `varchar` column serves `"1"` and is
  described with `"enum": ["0", "1"]`; the same choices on an `int` column serve `1` and are described
  with `[0, 1]` (`KenedoModel::castRecordValues()` casts by column). An optional choice field on a
  NOT NULL text column also admits `""` - that is what storing an absent or cleared value leaves.
- **A rule** (`type => rule`) is read in the authoring form, not the stored string: the read schema
  says `anyOf: [null, RuleAuthoring, RuleAuthoringRaw]`, with the vocabulary in its `$defs`
  (`ConfigboxRuleAuthoringHelper::getReadSchemaDefinitions()`).


## 18. `apiAppliesWhen` — the condition the artifacts state, where the form's is picked at run time

The generated schemas, record stubs and TypeScript types state a field's `appliesWhen`, and they are committed:
they must come out the same on every site. A form condition chosen from the store's saved settings breaks that -
`settings.oss_registered_since` hangs on `oss_mode` while a store has not set the One-Stop Shop up and on the Yes/No
`oss_registered` once it has, and a site in the other state generated different files. `apiAppliesWhen` names the
condition as the stored data says it (`array('oss_mode' => 'registered')`, true in both states); the form and the
runtime keep `appliesWhen`. Nothing else reads it (`ConfigboxTypeGenerator::getApiAppliesWhen()`).
