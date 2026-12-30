<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\AnswersModel::getPropertyDefinitions()
 * Table:      #__cbx_answers
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\AnswersModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_answers record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\AnswersModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordAnswer.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $assignment_custom_1                   Custom field 1 (this question only) — Free-text slot scoped to this answer's use in this question. Not interpreted by ConfigBox; readable in templates and formulas as `assignment_custom_1`.
 * @property string          $assignment_custom_2                   Custom field 2 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_2`.
 * @property string          $assignment_custom_3                   Custom field 3 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_3`.
 * @property string          $assignment_custom_4                   Custom field 4 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_4`.
 * @property bool|string     $available                             In stock — Whether this answer can currently be supplied. Availability is a SEPARATE axis from rules: an answer can pass every rule and still be unselectable because of this flag. The API reports the two independently as `applies` and `selectable`.
 * @property string          $availibility_date                     Back in stock — Date this answer is expected to be available again, shown to customers while `available` is off. Informational - it does not switch availability back on by itself.
 * @property int|string|null $calcmodel                             Price calculation — Calculation producing this answer's price. Applies while `price_calculated` is 1 and takes the place of `price` entirely.
 * @property int|string|null $calcmodel_recurring                   Recurring price calculation — Calculation producing this answer's recurring price. Applies while `price_recurring_calculated` is 1 and the product uses recurring pricing; takes the place of `price_recurring`.
 * @property int|string|null $calcmodel_weight                      Weight calculation — Calculation producing this answer's weight. Overrides `weight` when set.
 * @property bool|string     $default                               Default answer — Whether the engine picks this answer automatically - on start when the question prefills, and whenever a rule's `behavior_on_activation` or `behavior_on_inconsistency` asks for the default. At most one answer per question should carry it.
 * @property string          $desc_display_method                   Description placement — How the answer's description is presented - inline beside it, or behind a tooltip.
 * @property string|null     $description_de_DE                     de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB                     en-GB text of `description`; NULL when the request did not carry it
 * @property bool|string     $disable_non_available                 Block when out of stock — Whether an unavailable answer is unselectable or merely marked. Off lets a customer order it anyway.
 * @property string          $display_while_disabled                Rendering while inapplicable — Whether an answer whose rule does not hold is hidden entirely (`hide`), shown greyed out (`grey_out`), or treated like its question (`like_question`). New answers default to `grey_out`. Storefront only - the API always reports it with `applies:false`.
 * @property int|string      $id                                    Identifies the record on an update; empty or absent on a create.
 * @property string          $internal_name                         Internal name — Stable identifier for this answer, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers.
 * @property string          $option_custom_1                       Global custom field 1 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_1`.
 * @property string          $option_custom_2                       Global custom field 2 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_2`.
 * @property string          $option_custom_3                       Global custom field 3 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_3`.
 * @property string          $option_custom_4                       Global custom field 4 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_4`.
 * @property string|null     $option_custom_5_de_DE                 de-DE text of `option_custom_5`; NULL when the request did not carry it
 * @property string|null     $option_custom_5_en_GB                 en-GB text of `option_custom_5`; NULL when the request did not carry it
 * @property string|null     $option_custom_6_de_DE                 de-DE text of `option_custom_6`; NULL when the request did not carry it
 * @property string|null     $option_custom_6_en_GB                 en-GB text of `option_custom_6`; NULL when the request did not carry it
 * @property string          $option_image                          Answer Image — Not used in the built-in templates. You can use the data for custom templates. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property string          $option_picker_image                   Picker Image — Upload an image here and it will be shown instead of the radio button/checkbox. No effect on drop-down fields. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string      $ordering                              Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property float|string    $price                                 Price — Amount added to the configuration when this answer is selected, in the store's base currency and net of tax. Applies while `price_calculated` is 0; a calculated answer ignores it.
 * @property bool|string     $price_calculated                      Price is calculated — Which set of one-off price fields applies. 0 (the default) prices the answer with the static `price` and its group overrides. 1 prices it with the `calcmodel` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel` on an existing answer - a calculation on an answer priced statically is stored but never runs. On a create it is inferred from the calculation sent. The recurring price has its own switch, `price_recurring_calculated`.
 * @property string          $price_calculation_overrides           Price Calculation Overrides — Per customer group: a calculation that gives this answer's price in that group instead of `calcmodel`. JSON document as a STRING - assign the serialised form, not the array.
 * @property string          $price_overrides                       Price Overrides — Per customer group: a fixed price this answer has in that group instead of `price`. A group without an entry pays `price`. JSON document as a STRING - assign the serialised form, not the array.
 * @property float|string    $price_recurring                       Recurring price — Amount added to the recurring (subscription) total when this answer is selected. Only used when the product has recurring pricing enabled, and only while `price_recurring_calculated` is 0.
 * @property bool|string     $price_recurring_calculated            Recurring price is calculated — Which set of recurring price fields applies, independently of `price_calculated`. 0 (the default) prices the answer's recurring share with the static `price_recurring` and its group overrides. 1 prices it with the `calcmodel_recurring` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel_recurring` on an existing answer. On a create it is inferred from the calculation sent. Only meaningful when the product uses recurring pricing.
 * @property string          $price_recurring_calculation_overrides Recurring Price Calculation Overrides — Per customer group: a calculation that gives this answer's recurring price in that group instead of `calcmodel_recurring`. JSON document as a STRING - assign the serialised form, not the array.
 * @property string          $price_recurring_overrides             Price Recurring Overrides — Per customer group: a fixed recurring price this answer has in that group instead of `price_recurring`. JSON document as a STRING - assign the serialised form, not the array.
 * @property bool|string     $published                             Enable this answer? — You can disable this answer temporarily.
 * @property int|string|null $question_id                           Question — The question this answer belongs to. An answer cannot be moved between questions - create it under the target question instead.
 * @property string|array    $rules                                 Visibility rule — Condition deciding whether this answer applies. Empty means it always applies. A question can apply while one of its answers does not, which is the case that most often needs explaining - `GET /configuratorpage/explainQuestion` reports both. Authoring form (nested array) or the stored token stream.
 * @property float|string    $size_height                           Height — What this answer does to the height of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_height_calc` when one is set.
 * @property int|string|null $size_height_calc                      Height calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set.
 * @property float|string    $size_length                           Length — What this answer does to the length of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_length_calc` when one is set.
 * @property int|string|null $size_length_calc                      Length calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set.
 * @property string          $size_mode                             Effect on the size — How the sides given here change the size of one piece: `adds` adds them to the product's size, `at_least` makes each side at least that long. All `adds` are applied before the largest `at_least`.
 * @property float|string    $size_width                            Width — What this answer does to the width of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_width_calc` when one is set.
 * @property int|string|null $size_width_calc                       Width calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set.
 * @property string          $sku                                   SKU — Stock keeping unit for the component this answer represents. Carried onto order lines, so it is what an ERP or fulfilment integration matches on.
 * @property string|null     $title_de_DE                           de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB                           en-GB text of `title`; NULL when the request did not carry it
 * @property string          $visualization_image                   Visualization Image — This image will be inserted into the composite image once this answer gets selected. Please mind the stacking order value below. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string      $visualization_stacking                Image layer — Z-order of this answer's image in a layered product visualisation. Higher numbers draw on top.
 * @property float|string    $was_price                             Reference price — Struck-through price shown beside the answer's price to indicate a reduction, whether that price is static or calculated. Display only - it never enters a total. Leave at 0 for no reduction.
 * @property float|string    $was_price_recurring                   Recurring reference price — Struck-through price shown beside the answer's recurring price. Display only; never enters a total.
 * @property float|string    $weight                                Weight — Weight this answer contributes to the configuration, in the store's weight unit, used for shipping. Overridden by `calcmodel_weight` when one is set.
 */
class ConfigboxWriteAnswer extends stdClass {}
