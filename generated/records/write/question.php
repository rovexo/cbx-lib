<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\QuestionsModel::getPropertyDefinitions()
 * Table:      #__cbx_questions
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\QuestionsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_questions record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\QuestionsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordQuestion.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $answer_layout                        Answer layout — How a `radiobuttons` or `images` question lays out its answers in the configurator. `grid` (the default): tiles side by side, as many in a row as the column fits. `row`: one answer per row with the price at the right edge. `compact`: small buttons as wide as their text. `pictures`: large pictures, one to three in a row; a question without answer pictures shows as `grid`. Presentation only.
 * @property bool|string     $asproducttitle                       Use as product title — Whether the selected answer replaces the product name in cart lines, quotes and order confirmations.
 * @property string          $behavior_on_activation               On becoming applicable — What the engine does to this question's selection when its rule starts holding: `none` leaves it unanswered, `select_default` picks the answer flagged default, `select_any` picks the first available one.
 * @property string          $behavior_on_changes                  On engine-driven change — Whether the customer is asked to confirm when the engine changes this question's selection as a side effect of another choice. `silent` changes it and reports the change in `autoChanges`; `confirm` returns `needsConfirmation` and changes nothing until the call is repeated with `confirmed=1`.
 * @property string          $behavior_on_inconsistency            On selection becoming impossible — What happens to an existing selection that a later choice has made invalid: `deselect` clears it, `replace_with_default` substitutes the default answer, `replace_with_any` substitutes the first available one. The result is reported in `autoChanges`.
 * @property int|string|null $calcmodel                            Price calculation — Calculation producing this question's price from the customer's input. Applies to free-input questions - answer-based questions price through their answers.
 * @property int|string|null $calcmodel_id_max_val                 Maximum calculation — Calculation producing the upper bound, when `set_max_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration.
 * @property int|string|null $calcmodel_id_min_val                 Minimum calculation — Calculation producing the lower bound, when `set_min_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration.
 * @property int|string|null $calcmodel_recurring                  Recurring price calculation — Calculation producing the recurring (subscription) price. Only used when the product has recurring pricing enabled.
 * @property int|string|null $calcmodel_weight                     Weight calculation — Calculation producing this question's contribution to the configuration's total weight, used for shipping.
 * @property bool|string     $calendar_blocks_checkout             Stop checkout on outdated date — Whether a cart holding a date outside the minimum or maximum date by now is refused at checkout until the date is changed. Without a minimum or maximum date there is nothing to refuse. Unset means yes.
 * @property int|string|null $calendar_calc_max                    Maximum date calculation — The calculation returning the latest selectable date, when `calendar_validation_type_max` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question's date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit.
 * @property int|string|null $calendar_calc_min                    Minimum date calculation — The calculation returning the earliest selectable date, when `calendar_validation_type_min` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question's date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit.
 * @property string          $calendar_date_max                    Maximum date — The latest selectable date as YYYY-MM-DD, when `calendar_validation_type_max` is `date`.
 * @property string          $calendar_date_min                    Minimum date — The earliest selectable date as YYYY-MM-DD, when `calendar_validation_type_min` is `date`.
 * @property int|string      $calendar_days_max                    Maximum date offset — Days from today for the latest selectable date. 0 is today, 1 is tomorrow.
 * @property int|string      $calendar_days_min                    Minimum date offset — Days from today for the earliest selectable date. 0 is today, 1 is tomorrow.
 * @property string          $calendar_first_day                   First day of week — Which weekday the calendar picker starts on. Presentation only; it does not constrain what a customer may pick.
 * @property string          $calendar_validation_type_max         Maximum date mode — How the latest date a customer may pick is determined. `days` counts from today by `calendar_days_max`, `date` is the fixed day in `calendar_date_max`, `calculated` the date `calendar_calc_max` returns; `none` sets no upper bound. The store refuses a date beyond it, whoever sends it.
 * @property string          $calendar_validation_type_min         Minimum date mode — How the earliest date a customer may pick is determined. `days` counts from today by `calendar_days_min`, `date` is the fixed day in `calendar_date_min`, `calculated` the date `calendar_calc_min` returns; `none` sets no lower bound. The store refuses a date beyond it, whoever sends it.
 * @property string          $choices                              Choice list — Newline-separated values for a `choices` question, rendered as radio buttons. Unlike answer-based questions these carry no price, no rules and no ids - the stored selection is the literal text.
 * @property string          $default_value                        Default value — Pre-filled value for a free-input question, applied when the configuration starts. Only used when `prefill_on_init` is set. For an answer-based question use the answer's own default flag instead.
 * @property string          $desc_display_method                  Description placement — How the question's description is presented - inline under the title, or behind a tooltip.
 * @property string|null     $description_de_DE                    de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB                    en-GB text of `description`; NULL when the request did not carry it
 * @property string          $display_while_disabled               Rendering while inapplicable — Whether a question whose rule does not hold is hidden entirely or shown greyed out. Affects the storefront only - the API always reports it with `applies:false`.
 * @property bool|string     $drives_cart_quantity                 Entry is the quantity ordered — Text box only. When set, the entry (a whole number, at least 1) is the cart line's quantity: the cart line follows it, a quantity change in the cart writes it back through the engine, and calculations read it as the question's number. Prices stay per piece; the cart multiplies by the quantity.
 * @property string          $el_image                             Image — Illustration shown with the question. The record also carries `el_image_href` and `el_image_path`, both read-only. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string      $id                                   Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $info_calculation_1                   Calculation 1 of the text — The calculation whose result `{result1}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.
 * @property int|string|null $info_calculation_2                   Calculation 2 of the text — The calculation whose result `{result2}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.
 * @property int|string|null $info_calculation_3                   Calculation 3 of the text — The calculation whose result `{result3}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.
 * @property int|string|null $info_calculation_4                   Calculation 4 of the text — The calculation whose result `{result4}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.
 * @property int|string|null $info_calculation_5                   Calculation 5 of the text — The calculation whose result `{result5}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.
 * @property int|string      $info_decimals_1                      Decimal places of {result1} — How many decimal places `{result1}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property int|string      $info_decimals_2                      Decimal places of {result2} — How many decimal places `{result2}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property int|string      $info_decimals_3                      Decimal places of {result3} — How many decimal places `{result3}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property int|string      $info_decimals_4                      Decimal places of {result4} — How many decimal places `{result4}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property int|string      $info_decimals_5                      Decimal places of {result5} — How many decimal places `{result5}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property int|string      $info_decimals_weight                 Decimal places of {weight} — How many decimal places `{weight}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.
 * @property string|null     $info_text_de_DE                      de-DE text of `info_text`; NULL when the request did not carry it
 * @property string|null     $info_text_en_GB                      en-GB text of `info_text`; NULL when the request did not carry it
 * @property string|null     $info_unit_1_de_DE                    de-DE text of `info_unit_1`; NULL when the request did not carry it
 * @property string|null     $info_unit_1_en_GB                    en-GB text of `info_unit_1`; NULL when the request did not carry it
 * @property string|null     $info_unit_2_de_DE                    de-DE text of `info_unit_2`; NULL when the request did not carry it
 * @property string|null     $info_unit_2_en_GB                    en-GB text of `info_unit_2`; NULL when the request did not carry it
 * @property string|null     $info_unit_3_de_DE                    de-DE text of `info_unit_3`; NULL when the request did not carry it
 * @property string|null     $info_unit_3_en_GB                    en-GB text of `info_unit_3`; NULL when the request did not carry it
 * @property string|null     $info_unit_4_de_DE                    de-DE text of `info_unit_4`; NULL when the request did not carry it
 * @property string|null     $info_unit_4_en_GB                    en-GB text of `info_unit_4`; NULL when the request did not carry it
 * @property string|null     $info_unit_5_de_DE                    de-DE text of `info_unit_5`; NULL when the request did not carry it
 * @property string|null     $info_unit_5_en_GB                    en-GB text of `info_unit_5`; NULL when the request did not carry it
 * @property string|null     $info_unit_weight_de_DE               de-DE text of `info_unit_weight`; NULL when the request did not carry it
 * @property string|null     $info_unit_weight_en_GB               en-GB text of `info_unit_weight`; NULL when the request did not carry it
 * @property string          $input_restriction                    Accepted input — What a free-input question accepts: `integer`, `decimal`, or `plaintext` for unrestricted text. Only enforced when `validate` is set.
 * @property string          $internal_name                        Internal name — Stable identifier for this question, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers. Changing it breaks any formula that refers to it.
 * @property float|string    $maxval                               Maximum value — Highest value accepted, when `set_max_value` is `static`.
 * @property float|string    $minval                               Minimum value — Lowest value accepted, when `set_min_value` is `static`.
 * @property float|string    $multiplicator                        Price multiplier — Factor applied to the result of `calcmodel`. 1 leaves the calculated price unchanged.
 * @property int|string      $ordering                             Pos. — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $page_id                              Configurator page — The page this question belongs to. A question's product is the product of its page; moving a question between products is not supported.
 * @property bool|string     $prefill_on_init                      Prefill on start — Whether `default_value` is written into the configuration when it starts. Off leaves the question unanswered.
 * @property bool|string     $published                            Active — With this setting you can add the question, but have it disabled for now.
 * @property string          $question_css_classes                 CSS classes — Space-separated classes added to this question's wrapper element in the storefront. Presentation only.
 * @property string          $question_custom_1                    Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox; readable in templates and formulas as `question_custom_1`.
 * @property string          $question_custom_2                    Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_2`.
 * @property string          $question_custom_3                    Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_3`.
 * @property string          $question_custom_4                    Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_4`.
 * @property string|null     $question_custom_translatable_1_de_DE de-DE text of `question_custom_translatable_1`; NULL when the request did not carry it
 * @property string|null     $question_custom_translatable_1_en_GB en-GB text of `question_custom_translatable_1`; NULL when the request did not carry it
 * @property string|null     $question_custom_translatable_2_de_DE de-DE text of `question_custom_translatable_2`; NULL when the request did not carry it
 * @property string|null     $question_custom_translatable_2_en_GB en-GB text of `question_custom_translatable_2`; NULL when the request did not carry it
 * @property string          $question_type                        Input type — Which input the configurator renders, and therefore what a selection means. `radiobuttons`, `dropdown`, `images` and `checkbox` take an answer id; `textbox`, `textarea`, `slider`, `calendar`, `colorpicker`, `ralcolorpicker` and `choices` take a literal value; `upload` takes a file; `calculatedinfo` takes nothing, it shows `info_text` with calculated values in it. This list may be extended by installed CUSTOM types (their values come from the customization's views/question_* folders); a custom type declares its own selection semantics — read the question projection's `selectionFormat`/`selectionSchema` for the exact value shape. Fields that apply only to one type are ignored for the others. Fixed once the question is saved: a saved question can only change to a type that reads the same kind of selection and declares the same fields - `radiobuttons`, `dropdown`, `images` and `checkbox` among themselves, `textbox`, `textarea` and `choices` among themselves, a custom type whatever its class declares - because the question's rules, formulas and settings are written against what its selection is. Any other change is refused; create a new question instead.
 * @property bool|string     $required                             Required — Whether the configuration can be completed while this question is unanswered. A required question that a rule has disabled does not block completion - only questions that currently apply do.
 * @property string|array    $rules                                Visibility rule — Condition deciding whether this question applies. Empty means it always applies. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. Read `GET /configuratorpage/explainQuestion` to see why a rule currently holds or fails. Authoring form (nested array) or the stored token stream.
 * @property string          $set_max_value                        Maximum source — Where the upper bound comes from. `static` uses `maxval`; `calculated` uses the calculation in `calcmodel_id_max_val` and is re-evaluated as other answers change; `none` sets no upper bound.
 * @property string          $set_min_value                        Minimum source — Where the lower bound comes from. `static` uses `minval`; `calculated` uses the calculation in `calcmodel_id_min_val` and is re-evaluated as other answers change; `none` sets no lower bound.
 * @property bool|string     $show_in_overview                     Show in summaries — Whether this question appears in cart lines, quotes and order confirmations. `GET /cart/getCart` returns only the questions with this set - read `getConfiguration` for the complete configuration.
 * @property bool|string     $show_unit                            Show unit — Whether the `unit` text is rendered next to the input.
 * @property int|string|null $size_height_calc                     Height calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping.
 * @property int|string|null $size_length_calc                     Length calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping.
 * @property string          $size_mode                            Effect on the size — How the sides given here change the size of one piece: `adds` adds them to the product's size, `at_least` makes each side at least that long. All `adds` are applied before the largest `at_least`.
 * @property int|string|null $size_width_calc                      Width calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping.
 * @property float|string    $slider_steps                         Slider step — Increment the slider moves in. With a range of 0-100 and a step of 25 the customer can pick 0, 25, 50, 75 or 100.
 * @property bool|string     $text_calcmodel                       Show in configurator — Whether this question is rendered at all. Off makes it a computed value that still prices and still participates in rules, but that the customer never sees.
 * @property int|string      $textarea_rows                        Lines shown — How many lines high a `textarea` question's field is (1-50). It does not limit what is typed. Null: the usual height. Presentation only.
 * @property string|null     $title_de_DE                          de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB                          en-GB text of `title`; NULL when the request did not carry it
 * @property string          $title_display                        Title placement — Where the question's title is rendered relative to its input, or whether it is rendered at all.
 * @property string|null     $unit_de_DE                           de-DE text of `unit`; NULL when the request did not carry it
 * @property string|null     $unit_en_GB                           en-GB text of `unit`; NULL when the request did not carry it
 * @property string          $upload_extensions                    Allowed extensions — Comma-separated file extensions accepted by an `upload` question, e.g. `gif, jpg, png`. Empty allows any extension - validate on your own side if that matters.
 * @property string          $upload_mime_types                    Allowed MIME types — Comma-separated MIME types accepted by an `upload` question, e.g. `image/gif, image/jpeg`. Checked in addition to the extension list.
 * @property float|string    $upload_size_mb                       Maximum upload size — Largest accepted file, in megabytes. 0 or empty means no limit from ConfigBox - the host's PHP upload limits still apply and are usually lower.
 * @property bool|string     $validate                             Restrict input — Whether free-input values are checked against `input_restriction` and the min/max settings. With this off those fields are ignored.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - assignments (childentries)
 */
class ConfigboxWriteQuestion extends stdClass {}
