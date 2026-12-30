# `taxclassrates`

The tax rates of one geographic zone, one rate per tax class.

**Storage kind:** `derived` · **Column:** none

It sits on a geography record — a country, state, county or city — and edits that zone's row in
`#__cbx_tax_class_rates` (old name `#__configbox_tax_class_rates`) for every tax class that exists. You will not add one to a new model:
it is specific to the four geography models, and `taxclasstype` is what tells it which.

## Settings

| Setting | Meaning |
|---|---|
| `taxclasstype` | `'country'` \| `'state'` \| `'county'` \| `'city'` — which zone column keys the rates |

`taxclasstype` decides the key column (`country_id`, `state_id`, `county_id`, `city_id`) used in both
the join and the write. It must match the model the property is on; nothing checks that, and a
mismatch writes rates against the wrong zone.

The label shows only when the definition names one (`doesShowAdminLabel()`); the four geography
models do, with a tooltip that says which rate applies where. The rule: **the most specific place
wins** - a city's rate replaces the county's, state's, country's and the class default for addresses in
that city; rates are never added (`ConfigboxPrices::findRateForPlace()`, which products, fees and Commerce
documents all ask; a classic order applies the same rule to its frozen copy). A US store enters the
combined sales-tax rate on the most specific place.

## The record shape follows the data

The property does not map to one column. `getSelectsForGetRecord()` and `getJoinsForGetRecord()`
ask `Pricing\Tax\PlaceTaxRates`, which gives **one join and six selects per tax class**, aliased `tcr_<id>`, producing record keys:

| Key | Holds |
|---|---|
| `tax_rate_tcr_<taxClassId>` | the percentage rate; `null` when the zone has none of its own - 0 is a rate |
| `tax_code_tcr_<taxClassId>` | the reporting code |
| `tax_name_tcr_…`, `tax2_name_tcr_…`, `tax2_rate_tcr_…`, `tax2_compound_tcr_…` | the tax's name; a second tax's name, rate and whether it is charged on the first |

So the number of values is not fixed by the definition — it follows the tax classes that exist.
Generated artifacts describe the property, not the per-class values, because the per-class values
are not knowable from the definition alone. A consumer must read the tax classes first.

## Writing is delete-then-insert

`store()` deletes **every** rate row for this zone and re-inserts one per tax class where either the
rate or the code was submitted. Consequences worth knowing:

- A save that does not carry the fields **clears the zone's rates**. Unlike
  [`multiselect`](multiselect.md), this type does not distinguish absent from empty — there is no
  "no instruction" path. Partial updates through the API must include them.
- A tax class with an empty rate *and* an empty code gets no row at all. A code without a rate gets a row
  whose `tax_rate` is NULL. Both mean "no rate for this class here": the broader zone's rate applies.
  A field that was not sent counts as empty.
- **0 is a rate** (since 3.8.330): the zone is tax-free for that class. Until then a 0 below the country was
  ignored; the migration turned the stored ones into NULL.
- `check()` refuses anything that is not a number from 0 to 99.99 - a text would read as 0, and make the
  zone tax-free.
- The delete step is skipped when `$data->id` is `0`, since a zone being created has nothing to
  clear; the insert step runs either way. In practice the id is always set by then —
  `KenedoModel::store()` writes the new key onto the data object *before* it calls any property's
  `store()` — so rates can be entered on the same save that creates the zone.

Rates are read in the admin's notation, in every language (`KenedoPropertyNumber::readLocalizedNumber()`).

Being `derived`, it contributes no column to the base table and `storeExternally` does not apply.

@see multiselect.md — the other type whose values live in another table
@see ../com_configbox_calculation_engine.md
@see ../../admin-guide/commerce/set-up-taxes.md — tax classes and zones from the operator's side
