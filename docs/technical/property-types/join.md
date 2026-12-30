# `join`

An integer foreign key, with the referenced record's display value joined in so lists and forms can
show something a human recognises.

**Storage kind:** `column` · **Column:** `int unsigned`

Use it whenever a field points at exactly one row of another model. Use
[`multiselect`](multiselect.md) when several may be picked, [`pseudojoin`](pseudojoin.md) when the
options come from a model method and the stored value is a string, and
[`calculation`](calculation.md) for a calculation reference specifically — it is a `join` subclass
with the extras that case needs.

## Settings

| Setting | Meaning |
|---|---|
| `modelClass` | The model being referenced |
| `modelMethod` | How to fetch its records — usually `getRecords` |
| `propNameKey` | The referenced property holding the key. Usually `id` |
| `propNameDisplay` | The referenced property shown to the user |
| `defaultlabel` | Placeholder for the picker |
| `default` | Pre-selected value on a new record |
| `groupby` | Group the options by another property's value |
| `dropdownOrdering` | Order of the option list |
| `lockedAfterStore` | Once set, render read-only (value kept in a hidden input) |
| `parent` | Marks a parent relationship — makes selects and joins recurse, see below |
| `joinAdditionalProps` | Pull further properties of the referenced model into the record |
| `filterparents` | Offer the referenced model's list filters on this list too |
| `isPseudoJoin` | Suppress the SQL join — see below |
| `pickerSearch` | Search the options on the server once the referenced table is large — see below |

## What reads produce

Besides the key itself, a read exposes `<name>_display_value` carrying `propNameDisplay`'s value
from the referenced record. That is what list cells and the picker's current label use, and it is
why a join costs nothing extra to display.

### `joinAdditionalProps`

When the display value is not enough, name further properties of the referenced model to pull into
the record:

```php
'joinAdditionalProps' => array(
    array('propertyName' => 'sku'),
    array('propertyName' => 'price', 'selectAliasOverride' => 'product_price'),
),
```

Without `selectAliasOverride` the key is prefixed
`joinedby_<property>_to_<parentModel>_<property>` — verbose but collision-proof. With it you choose
the key. A named property that does not exist on the referenced model is **logged and skipped**, not
thrown — so a typo here shows up as a silently missing key, not an error.

Every joined key arrives in the type the referenced model's own read serves the column in
(`getSelectCasts()`, applied by `KenedoModel::castRecordValues()`): an id or other int column as an
int, a decimal as a float, text and varchar flags as strings, NULL when the join finds nothing. The
joined `*_display_value` is a label and always a string.

### `parent`

`'parent' => 1` says the referenced model is this record's parent, and makes select and join building
**recurse** into that model's own joins — so a page's record can carry its product's fields, and the
product's joins in turn. It is what makes a hierarchy readable in one query. Recursion follows
`parent` only, so a non-parent join stops at one level and stays cheap.

`filterparents` is the list-view counterpart: the referenced model's filters are offered above this
list as well, so a page list can be filtered by product.

## `pickerSearch` — a select that searches on the server

A join renders every record of the referenced model into its select. That is right for a hundred
pages or currencies and wrong for a parts catalogue of fifty thousand: the form took seconds to open
and the browser choked on the options. `pickerSearch` declares the alternative:

```php
'pickerSearch' => array('fields' => array('part_number', 'title'), 'threshold' => 200, 'limit' => 50, 'minChars' => 0),
```

- `fields` — what an option shows, joined with ` - `, and what a search matches. Below the threshold
  the select still lists every record, labelled this way (so "number - title" is searchable in both
  modes). Defaults to `propNameDisplay` alone.
- `threshold` — records in the referenced table above which the select renders only the stored
  selection and asks the server as the admin types (`data-picker-search-url` on the select; Tom
  Select's remote mode in `assets/javascript/tomselect.js`). Default 200.
- `limit` — matches per answer (default 50); `minChars` — typed before the first search (default 0,
  so the list opens with the first matches for an empty term and never looks broken).

The search runs through `src/Store/Controllers/Admin/PickerController.php` (`task=search&model=…&property=…&term=…`),
admin-gated, and refuses any property that did not declare `pickerSearch` — it is not a way to read a
table. The referenced model answers with **`searchForPicker($term, $limit, $fields)`** when it has one
(a prepared `LIKE` query with a `LIMIT`, the way a large table wants to be asked —
`ConfigboxModelParts` puts numbers starting with the term first); without it the property filters
the records of `modelMethod` in PHP, which works but loads them all.

A select outside a property can use the same search: render it with the property's
`getPickerSearchUrl()` in `data-picker-search-url` (the order screen's add-a-part select does), and
`admin.js` enhances it like a join.

## `isPseudoJoin` — two unrelated uses

This flag means "do not emit the SQL join", and it is set for two different reasons that must not be
confused:

1. **An alias collision.** Two joins onto the *same* parent model would alias to the same table name.
   `party.owner_agent_party_id` and `party.default_billing_address_id` are genuine integer FKs that
   suppress the join for this reason.
2. **A picker with no table behind it** — options come from a model *method*, and the stored value is
   a **string** key. That case is now its own type: [`pseudojoin`](pseudojoin.md).

If you are choosing between them: a picker keyed by an integer id is a `join`; one keyed by a string
is a `pseudojoin`. Use 1 only when you genuinely have two joins to one model and have to break the
collision.

## Notes

- `defaultlabel` is the picker's **placeholder**, not a "none" option. On a required reference it
  reads like a prompt ("Select Configurator Page"). Optionality comes from `required`, not from the
  presence of this label — reading it as a "none" choice produced a field described as optional when
  it was not.
- `propNameDisplay` must exist on the referenced model, or the property throws on read —
  deliberately, since the alternative is a silently empty column in every list. `propNameKey` gets
  the same treatment, with a message naming both models.
- `lockedAfterStore` is for a reference that must not move once the record exists — reparenting
  would orphan its children. The value still posts, from a hidden input, so the save round-trips.
- `storeExternally` composes correctly here: `getJoinsForGetRecord()` calls the parent first, so an
  externally stored join emits both the external-table join and the referenced-model join.

@see pseudojoin.md · calculation.md · multiselect.md
