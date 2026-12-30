# `translatable`

A text value per active language, stored in `#__cbx_strings` (old name `#__configbox_strings`) — an EAV table, not a column on
the model's own table.

**Storage kind:** `derived` · **Column:** none

Use it for **every** text a customer reads: product and question titles, answer labels, descriptions,
anything that appears in the storefront. Use [`string`](string.md) for text that only ever reaches
the operator — an internal note, a SKU, a template name. Getting this wrong is expensive in one
direction only: a `string` that should have been translatable means a migration plus re-entry of
every value, whereas an over-translated internal field just shows one input per language.

## Settings

| Setting | Meaning |
|---|---|
| `langType` | **Required.** The `type` discriminator identifying this field's strings in `#__cbx_strings` |
| `defaultlabel` | Placeholder |
| `options` | `ALLOW_RAW` / `ALLOW_HTML`, and `USE_TEXTAREA` / `USE_HTMLEDITOR` for the widget |
| `editorWidth` / `editorHeight` | WYSIWYG size, as for `string`. Only with `USE_HTMLEDITOR` |

`langType` is an integer that must be **unique across the whole install** — it is the only thing
separating one field's strings from another's in a single shared table. Reusing a number silently
merges two fields' translations.

**Each translatable field needs a type of its own** — also across models, because the strings are
keyed by type and *record id*: two fields of two models with one type write into the same rows
wherever their records' ids meet, and saving one deletes or overwrites the other. (In 3.8.590 Store
information's imprint and a question's info unit shared 166, so saving question 1 wiped the imprint of
store 1; 3.8.590 and 3.8.610 moved the imprint and the accessibility statement to 172 and 171.)

| | |
|---|---|
| Taken by the stock models (4.0) | 1, 3–6, 11, 13–15, 17–20, 24–26, 29–33, 35–40, 42–47, 50–55, 60–61, 80–89, 93–94, 100–101, 105, 120–121, 130–131, 140–142, 150, 160–172, 900–901, 9001–9002 |
| Free for a store's own fields | **20000 and up** — CBX itself never takes a number there |

`php cli/joomla.php configbox:strings:check` loads every model of the component and of the
customization folder, reads its fields with `getProperties()` (a store's own fields included) and
fails with exit code 1 when two fields share a type; `--list` prints every type in use. Run it after
adding a translatable field, and in a store's deploy check.

The form renders one input per active language, the store's default language first
(`KenedoLanguageHelper::getFormLanguages()`). With more than four languages the fifth and later ones are folded
away behind a button. Where the store has the AI add-on and a model to translate with, the button **Translate** fills the
other languages from the default one; nothing is saved before the form is. Parts, hooks and the event:
[catalogue translation](../../customization/com_configbox_catalogue_translation.md#the-button-translate-on-a-form).

## What a record carries

Three kinds of key, for a property named `title`:

| Key | Holds |
|---|---|
| `title` | the **current** language's text |
| `title_en_GB` | the English text |
| `title_de_DE` | the German text |

One per **active** language. Because that set is per-install, the committed generated artifacts
describe only the bare key — a consumer cannot know the per-language keys from the schema alone and
must read the install's active languages.

## Building the key

```php
$key = KenedoLanguageHelper::getTranslationKey($this->propertyName, $tag);   // title_en_GB
```

**Never concatenate it yourself.** The key was assembled by hand in six places, and three of them
were only found by chasing a failing test — one of which, `checkForDuplicateUrlSegment()`, is silent
when the key does not resolve. A key built by concatenation has no single definition to grep for.

Keys used a hyphen (`title-en-GB`) until 2026-07-27. See the breaking-changes log.

## Storage

Reads `LEFT JOIN` `#__cbx_strings` on `type = langType AND key = <record id> AND language_tag
= <tag>`, and `appendDataForGetRecord()` adds the per-language keys.

Writes loop over the active languages and, per language:

- no value at all (`NULL`, or the key is not there) → the stored text stays
- a non-empty text → `REPLACE INTO #__cbx_strings`
- an empty text (`''`) → **`DELETE`** of that row

So an emptied translation does not become an empty string, it ceases to exist. Absence and
emptiness are the same state here, which is why there is no way to store a deliberately blank
translation distinct from an unset one.

`delete()` removes every language's row for the record, keyed on `type` + `key`. It does **not**
call the parent, which is harmless — a `derived` property has nothing external to clean up.

`check()` on a `required` translatable demands a value in the store's **default language** only (Settings, **Default
language**; the first active language where none was chosen). A language without a text shows the default language's. A
property type of your own that needs more overrides `getRequiredLanguages()`. Until 4.2 every active language was required.

Reads are batched: `preload()` fetches many records' strings at once and `forget()` drops the cache,
which the model calls after any write. If you write to `#__cbx_strings` with hand SQL, call
`Cbx::get(TextsOfRead::class)->forget()` (old name: `KenedoPropertyTranslatable::forget()`) or subsequent reads in the same request serve stale text.

Because it is `derived`, this property contributes **no** column to the model's own table, type
generation excludes it from anything describing that table, and `storeExternally` does not apply.

@see string.md — for text the customer never sees
@see ../../migration-to-cb4/breaking-changes-log.md
@see ../../customization/com_configbox_language_overrides.md — overriding shipped texts
