<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomItemsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_items
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomItemsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_items record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomItemsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsRow.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property array           $choices                   Grid — For kind `choice`: the cells, one per answer (or pair of answers) - `{row_answer_id, column_answer_id, part_id}`. `column_answer_id` is 0 without a second question. A `part_id` of null says the combination needs no part; an answer with no cell is undecided and resolves to a problem line. Sending the field replaces every cell; leaving it out keeps them. A shape the property declares - see the JSON schema.
 * @property int|string|null $column_question_id        Second question to choose by — For kind `choice`, optional: a second question - the grid's columns. Empty for a one-dimensional grid.
 * @property float|string    $cut_length                Cut length — Length of one piece in `cut_unit`. `cut_length_calculation_id` wins when set; one of the two is required for a cut row.
 * @property int|string|null $cut_length_calculation_id Cut length calculation — A calculation giving the length of one piece in `cut_unit`.
 * @property float|string    $cut_pieces                Pieces — Number of pieces per configured unit, for a cut row. Empty means one; `cut_pieces_calculation_id` wins when set.
 * @property int|string|null $cut_pieces_calculation_id Pieces calculation — A calculation giving the number of pieces. Empty means the fixed `cut_pieces`.
 * @property string          $cut_unit                  Cut unit — The unit the cut dimensions are given in: `mm`, `cm`, `m` or `in`. The consumption is converted to the part's own unit (m, m2, ...).
 * @property float|string    $cut_width                 Cut width — Width of one piece in `cut_unit`, for sheet material. Empty for a length-only cut.
 * @property int|string|null $cut_width_calculation_id  Cut width calculation — A calculation giving the width of one piece in `cut_unit`.
 * @property int|string|null $group_id                  Group — The group this row sits in, or empty. The group must belong to the same product.
 * @property int|string      $id                        Identifies the record on an update; empty or absent on a create.
 * @property bool|string     $is_finished_item          Is the finished item — When true and the row applies, the part IS the configured product as the ERP stocks it; the other lines become informational.
 * @property string          $kind                      Kind — How the part is chosen: `part` (a fixed part, `part_id`), `choice` (a grid over the answers of `row_question_id` and optionally `column_question_id`, see `choices`), `pattern` (the part whose number `part_number_pattern` yields from the chosen answers' SKUs), `kit` (every part of `kit_id`, times the kit's quantities), or the key of a custom kind this install ships (a class under bom_row_kinds - `runlength` comes with the component); a custom kind takes its settings through `ksetting_<kind>_<field>` fields.
 * @property int|string|null $kit_id                    Kit — For kind `kit`: the kit whose parts this row needs. A product transfer matches it by name on the target install.
 * @property string          $measure                   Measure — `quantity` - a number or a calculation - or `cut` - pieces x length (x width) in `cut_unit`, with the consumption in the part's unit derived from them.
 * @property string          $note                      Note — A maintainer's note. Never on an order.
 * @property int|string      $ordering                  Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $part_id                   Part — The part this row needs, by its catalogue id. Required for kind `part`, ignored otherwise.
 * @property string          $part_number_pattern       Part number pattern — For kind `pattern`: the part number with placeholders in braces naming the product's questions by internal name - `PRF-{frame}-{width}`. Each is replaced by the chosen answer's SKU (or the typed value for a question without answers); the part with the resulting number is the line's part.
 * @property int|string|null $product_id                Product — The product whose materials list this row belongs to. A row cannot move between products.
 * @property bool|string     $published                 Active — An inactive row is ignored by the resolver.
 * @property float|string    $quantity                  Quantity — Fixed quantity per configured unit, in the part's unit. Overridden by `quantity_calculation_id` when that is set.
 * @property int|string|null $quantity_calculation_id   Quantity calculation — A calculation of this product whose result is the quantity per configured unit. Empty means the fixed `quantity` is used.
 * @property string          $rounding                  Rounding — `none`, `whole` (up to a whole unit) or `pack` (up to a multiple of the part's pack size). Applied once, on the line total.
 * @property int|string|null $row_question_id           Question to choose by — For kind `choice`: the question whose answers pick the part - the grid's rows. Must be a question of the product with predefined answers.
 * @property string|array    $rules                     Condition — Condition over the configuration deciding whether this row applies. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. Authoring form (nested array) or the stored token stream.
 * @property float|string    $scrap_percent             Scrap percent — Percentage added to the quantity for waste, applied before rounding. 0 for none.
 * @property string          $valid_from                Valid from — Date from which the row applies, or empty. For a part changeover on a known date.
 * @property string          $valid_to                  Valid to — Last date on which the row applies, or empty.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - attributes (childentries)
 *   - kind_settings (bomkindsettings)
 */
class ConfigboxWriteMaterialsRow extends stdClass {}
