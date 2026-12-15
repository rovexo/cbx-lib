# Customization — Custom Materials Row Kinds (what no grid, pattern or kit expresses)

How to add your own **kind of materials row** to CBX: a small PHP class that decides which parts a
row needs for a configuration when the four shipped kinds — a fixed part, a grid chosen by answer, a
part-number pattern, a kit — cannot say it. "Fill a run length with standard segments plus a joiner
between every two and an end cap at each end" is an algorithm, not a condition; a custom kind is where
it lives, without forking the resolver.

Read `com_configbox_customization_overview.md` first, and the admin guide's
`admin-guide/materials/` for what a materials list is. All paths are relative to the component root
`docroot/components/com_configbox/`; `getDirCustomization()` is
`KenedoPlatform::p()->getDirCustomization()`. Source references are point-in-time (component
**3.8.41**); verify against the code.

---

## 0. When a kind is the answer — and when it is not

Most "special" rows are not special:

- **A different part per answer** is a grid (`choice`), decided cell by cell in the row form.
- **A part number assembled from the answers' SKUs** (`PRF-{frame}-{width}`) is a pattern.
- **Always the same bundle** is a kit.
- **A quantity that depends on the configuration** is the row's *Quantity from a calculation*, or a
  cut (`pieces × length × width`), with scrap and rounding on top — every kind gets those.
- **A row that applies only sometimes** is the row's condition (*When*), written like a question's rule.

Write a kind when the *set* of parts, or their counts relative to one another, follows a rule of its
own: a run length in segments, a stair with a riser per step and a stringer per side, a grid of
fixing points at a pitch, a cable cut from a drum with a connector per end. The kind yields parts
and factors; the resolver turns them into lines — the row's quantity pipeline, scrap, rounding, the
order position's quantity, the attributes, the reasons, the problem lines — so a kind never repeats
any of that.

---

## 1. How a kind resolves to your class

`ConfigboxBomRowKindRegistry::getKinds()` (`classes/ConfigboxBomRowKindRegistry.php`) scans two
folders once per request:

| Folder | Class | Who ships it |
|---|---|---|
| `classes/bom_row_kinds/<key>.php` | `ConfigboxBomRowKind<Key>` | the component (`runlength` is the shipped example) |
| `<getDirCustomization()>/bom_row_kinds/<key>.php` | `CustomBomRowKind<Key>` | you |

The **file name is the key**: lowercase letters, digits and underscores, starting with a letter
(`stair_run` → `CustomBomRowKindStairRun`). The key is what a row stores in `kind`, next to the
stock `part`, `choice`, `pattern` and `kit` — so those four are refused as file names, and a
customization file whose key the component already ships is skipped with a log line (a stock kind
cannot be shadowed, the same rule as rule conditions and calc term types).

The class must extend `ConfigboxBomRowKind` (`classes/ConfigboxBomRowKind.php`). A file that does
not define the expected class is logged and skipped; the rest of the list keeps working.

---

## 2. The contract

```php
abstract class ConfigboxBomRowKind {
    abstract public function getKey();           // the file name
    abstract public function getLabel();         // the radio label in the row form's "Which part"
    abstract public function getConfigFields();  // the settings, declared like a part source's
    public function getConfigurationProblem($settings);          // '' when complete, else one sentence
    abstract public function resolve(array $row, $settings, array $selections, ConfigboxBomRowKindContext $context);
    public function getPossiblePartNumbers(array $row, $settings); // for the check and where-used
    public function describe($row, $settings);   // one line for listings and the change log
}
```

### 2.1 Settings

`getConfigFields()` returns the same field arrays a part-source adapter or a payment provider
returns — `name`, `type` (`text` | `select` | `toggle` | `info`), `label`, and optionally `required`,
`choices`, `default`, `helpText`, `showWhen`. They render as rows of the **row form** when your kind
is chosen (the arrangement of a part source's adapter fields: real form rows, shown for the chosen
kind), and are stored in the row's `kind_settings` blob. Over the entity API and MCP the same fields
are written as `ksetting_<key>_<name>`; a field a request leaves out keeps what is stored, or takes
its default on a new row. `required` is advisory on the form; the refusal a row gets on save comes
from **`getConfigurationProblem()`** — return a sentence naming what is missing, and the row will
not store until it is there. The same sentence is the check's finding for a stored row whose settings
went stale.

Keep settings plain text where you can (part numbers, an internal name, a number): they travel in the
spreadsheet's `settings` column as `name=value | name=value`, in a product transfer, and in a product
copy without any help from you.

### 2.2 Resolving

`resolve()` gets the row (its record as the resolver loads it: `id`, `product_id`, `quantity`,
`kind_settings`, …), the settings as a `KStorage`, the selections (`question id => selection`) and a
**context** with the lookups a kind needs, so a kind never queries on its own:

| `$context->` | Gives |
|---|---|
| `getSelection($internalName)` | the selection of a question of this product by its internal name, `''` when none |
| `getSku($internalName)` | the chosen answer's SKU |
| `getNumber($source)` | a number from a question's typed value (its internal name), a calculation (`calc:<id>`), or a fixed number; `null` when nothing numeric |
| `hasPart($partNumber)` | whether the catalogue has the number |
| `getProductId()` | the product |

It returns a **`ConfigboxBomRowKindYield`**:

```php
$yield = new ConfigboxBomRowKindYield();
$yield->part('SEG-1000', 3, 'a run of 2750 mm in segments of 1000');  // part number, factor, reason
$yield->part('JOIN', 2, 'one joiner between every two segments');
$yield->skip('no end caps on an open run');       // a reason among "rows that did not apply"
return $yield;

return $yield->fail('No run length - nothing is chosen for runlen');  // ONE problem line for the row
```

Each `part()` becomes a line: the factor multiplies the row's own quantity (so a row set to
*Quantity 2* doubles every part you yield), then scrap, rounding and the order position's quantity
apply as for any row. A part number the catalogue lacks becomes a problem line carrying the number.
An exception thrown in `resolve()` becomes a problem line too — never a dead resolution.

### 2.3 The check and where-used

`getPossiblePartNumbers()` lists every part number the row *can* yield, without a configuration.
The materials check reports each one the catalogue lacks, and a part's where-used (and its delete
guard) counts the row. Return `array()` only when the kind truly cannot say.

---

## 3. The shipped example: `runlength`

`classes/bom_row_kinds/runlength.php` is the reference — read it whole, it is short. It fills a run
length with standard segments, a joiner between every two, an end cap at each end, an optional short
segment for the remainder (else the last standard segment rounds up). The short segment may carry a
length of its own: then the remainder takes as many of them as it needs, and a standard segment
instead when they would add up to one (a 1,400 mm remainder with 1,000 mm short pieces is two of
them; 2,500 mm would be three, so it becomes a 3,000 mm standard segment). Without a length the short
segment is one piece cut to the remainder. Its settings are text: where the length comes from (an
internal name, `calc:<id>` or a number), the unit, the segment's part number and length, the optional
short part number and length, the joiner and end-cap numbers. `getConfigurationProblem()` insists on a
length source and a segment with a positive length; `getPossiblePartNumbers()` returns the four
numbers.

`tests/specs/api/materials-custom-kinds.spec.ts` in the Joomla dev site drives it end to end and
is a good template for testing your own kind.

---

## 4. Language, and where the strings go

Wrap every label and sentence in `KText::_()` / `KText::sprintf()` as the example does; the German
(or any) strings go in your customization's language override
(`com_configbox_language_overrides.md`). Keys are the English text upper-cased; avoid `"`, `()`,
`;`, `$` and `{}` in them — the ini format cannot hold those.

---

## 5. Checklist

1. `bom_row_kinds/<key>.php` under the customization dir, class `CustomBomRowKind<Key>`.
2. `getConfigFields()` declared; `getConfigurationProblem()` names what is missing.
3. `resolve()` yields part numbers with factors and reasons; fails with a sentence when it cannot.
4. `getPossiblePartNumbers()` lists the numbers, `describe()` says the row in one line.
5. Open the row form: the kind is on the radio, its fields show when chosen, the status row reports.
6. *Preview* the product with the selections that matter; *Check* the list; save a reference
   configuration so the next change to the kind is caught.
