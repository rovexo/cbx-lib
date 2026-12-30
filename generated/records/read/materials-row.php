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
 * Shape of one #__cbx_bom_items record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomItemsModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/materials-row.json.
 *
 * @property array   $choices                                 Grid — For kind `choice`: the cells, one per answer (or pair of answers) - `{row_answer_id, column_answer_id, part_id}`. `column_answer_id` is 0 without a second question. A `part_id` of null says the combination needs no part; an answer with no cell is undecided and resolves to a problem line. Sending the field replaces every cell; leaving it out keeps them. [derived, a shape the property declares - see the JSON schema; applies when kind in [choice]]
 * @property ?int    $column_question_id                      Second question to choose by — For kind `choice`, optional: a second question - the grid's columns. Empty for a one-dimensional grid. [int unsigned NULL; references question; applies when kind in [choice]]
 * @property ?string $column_question_id_display_value        derived; display value of the referenced record, NULL when unset
 * @property ?float  $cut_length                              Cut length — Length of one piece in `cut_unit`. `cut_length_calculation_id` wins when set; one of the two is required for a cut row. [decimal(20,4) NULL; applies when measure in [cut]]
 * @property ?int    $cut_length_calculation_id               Cut length calculation — A calculation giving the length of one piece in `cut_unit`. [int unsigned NULL; references calculation; applies when measure in [cut]]
 * @property ?string $cut_length_calculation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?float  $cut_pieces                              Pieces — Number of pieces per configured unit, for a cut row. Empty means one; `cut_pieces_calculation_id` wins when set. [decimal(20,4) NULL; applies when measure in [cut]]
 * @property ?int    $cut_pieces_calculation_id               Pieces calculation — A calculation giving the number of pieces. Empty means the fixed `cut_pieces`. [int unsigned NULL; references calculation; applies when measure in [cut]]
 * @property ?string $cut_pieces_calculation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $cut_unit                                Cut unit — The unit the cut dimensions are given in: `mm`, `cm`, `m` or `in`. The consumption is converted to the part's own unit (m, m2, ...). [varchar(10) NOT NULL; form-required; logical: enum; applies when measure in [cut]]
 * @property ?float  $cut_width                               Cut width — Width of one piece in `cut_unit`, for sheet material. Empty for a length-only cut. [decimal(20,4) NULL; applies when measure in [cut]]
 * @property ?int    $cut_width_calculation_id                Cut width calculation — A calculation giving the width of one piece in `cut_unit`. [int unsigned NULL; references calculation; applies when measure in [cut]]
 * @property ?string $cut_width_calculation_id_display_value  derived; display value of the referenced record, NULL when unset
 * @property ?int    $group_id                                Group — The group this row sits in, or empty. The group must belong to the same product. [int unsigned NULL; references materials-group]
 * @property ?string $group_id_display_value                  derived; display value of the referenced record, NULL when unset
 * @property ?string $group_published                         derived; selected by the `group_id` property, uncast, NULL when its join finds nothing
 * @property ?string $group_rules                             derived; selected by the `group_id` property, uncast, NULL when its join finds nothing
 * @property ?string $group_title                             derived; selected by the `group_id` property, uncast, NULL when its join finds nothing
 * @property int     $id                                      ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_finished_item                        Is the finished item — When true and the row applies, the part IS the configured product as the ERP stocks it; the other lines become informational. [varchar(1) NOT NULL; logical: boolean; applies when kind in [part]]
 * @property string  $kind                                    Kind — How the part is chosen: `part` (a fixed part, `part_id`), `choice` (a grid over the answers of `row_question_id` and optionally `column_question_id`, see `choices`), `pattern` (the part whose number `part_number_pattern` yields from the chosen answers' SKUs), `kit` (every part of `kit_id`, times the kit's quantities), or the key of a custom kind this install ships (a class under bom_row_kinds - `runlength` comes with the component); a custom kind takes its settings through `ksetting_<kind>_<field>` fields. [varchar(20) NOT NULL; form-required; logical: enum]
 * @property ?string $kind_settings                           Kind settings — For a custom kind: its settings, written through the `ksetting_<kind>_<field>` fields the kind declares (see the row form) - the blob itself is not written directly. [mediumtext NULL]
 * @property ?int    $kit_id                                  Kit — For kind `kit`: the kit whose parts this row needs. A product transfer matches it by name on the target install. [int unsigned NULL; references materials-kit; applies when kind in [kit]]
 * @property ?string $kit_id_display_value                    derived; display value of the referenced record, NULL when unset
 * @property ?string $kit_name                                derived; selected by the `kit_id` property, uncast, NULL when its join finds nothing
 * @property string  $measure                                 Measure — `quantity` - a number or a calculation - or `cut` - pieces x length (x width) in `cut_unit`, with the consumption in the part's unit derived from them. [varchar(20) NOT NULL; form-required; logical: enum]
 * @property string  $note                                    Note — A maintainer's note. Never on an order. [varchar(255) NOT NULL]
 * @property int     $ordering                                Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $part_id                                 Part — The part this row needs, by its catalogue id. Required for kind `part`, ignored otherwise. [int unsigned NULL; references part; applies when kind in [part]]
 * @property ?string $part_id_display_value                   derived; display value of the referenced record, NULL when unset
 * @property ?string $part_number                             derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?float  $part_pack_size                          derived; selected by the `part_id` property, cast like its source column, NULL when its join finds nothing
 * @property ?string $part_status                             derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_title                              derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_unit                               derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_number_pattern                     Part number pattern — For kind `pattern`: the part number with placeholders in braces naming the product's questions by internal name - `PRF-{frame}-{width}`. Each is replaced by the chosen answer's SKU (or the typed value for a question without answers); the part with the resulting number is the line's part. [varchar(255) NULL; applies when kind in [pattern]]
 * @property ?int    $product_id                              Product — The product whose materials list this row belongs to. A row cannot move between products. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value                derived; display value of the referenced record, NULL when unset
 * @property ?string $product_title                           derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property string  $published                               Active — An inactive row is ignored by the resolver. [varchar(1) NOT NULL; logical: boolean]
 * @property float   $quantity                                Quantity — Fixed quantity per configured unit, in the part's unit. Overridden by `quantity_calculation_id` when that is set. [decimal(20,4) NOT NULL; form-required; applies when measure in [quantity]]
 * @property ?int    $quantity_calculation_id                 Quantity calculation — A calculation of this product whose result is the quantity per configured unit. Empty means the fixed `quantity` is used. [int unsigned NULL; references calculation; applies when measure in [quantity]]
 * @property ?string $quantity_calculation_id_display_value   derived; display value of the referenced record, NULL when unset
 * @property string  $rounding                                Rounding — `none`, `whole` (up to a whole unit) or `pack` (up to a multiple of the part's pack size). Applied once, on the line total. [varchar(20) NOT NULL; form-required; logical: enum]
 * @property ?int    $row_question_id                         Question to choose by — For kind `choice`: the question whose answers pick the part - the grid's rows. Must be a question of the product with predefined answers. [int unsigned NULL; references question; applies when kind in [choice]]
 * @property ?string $row_question_id_display_value           derived; display value of the referenced record, NULL when unset
 * @property ?string $rules                                   Condition — Condition over the configuration deciding whether this row applies. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. [text NULL; logical: json]
 * @property float   $scrap_percent                           Scrap percent — Percentage added to the quantity for waste, applied before rounding. 0 for none. [decimal(20,4) NOT NULL]
 * @property ?string $valid_from                              Valid from — Date from which the row applies, or empty. For a part changeover on a known date. [date NULL]
 * @property ?string $valid_to                                Valid to — Last date on which the row applies, or empty. [date NULL]
 */
class ConfigboxRecordMaterialsRow extends stdClass {}
