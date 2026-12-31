/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Ambient record types for every ConfigBox entity, one interface per generated record
 * class - the JS twin of generated/records/read/*.php, same names, same field set. Records
 * reach the frontend as JSON, so numeric casts survive as numbers.
 *
 * Regenerate: php cli/joomla.php configbox:generate-types
 */

/** One #__cbx_address record, as Rovexo\CbxCore\Customer\Models\AddressModel::getRecord() returns it. */
interface ConfigboxRecordAddress {
	/** City — City or town name. [varchar(255) NOT NULL] */
	city: string;
	/** Country — ISO 3166-1 alpha-2 country code (e.g. US, CA, DE). [char(2) NOT NULL] */
	country_code: string;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Email — Contact address for this delivery. [varchar(255) NOT NULL] */
	email: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Label — Short name distinguishing this address from the party's others, e.g. `HQ`. [varchar(255) NOT NULL] */
	label: string;
	/** Address line 1 — Street and number. [varchar(255) NOT NULL] */
	line1: string;
	/** Address line 2 — Additional address line. [varchar(255) NOT NULL] */
	line2: string;
	/** Company — Company name on the address, when delivering to a business. [varchar(255) NOT NULL] */
	organization: string;
	/** Party — The party this address belongs to. [int unsigned NULL; form-required; references party] */
	party_id: number | null;
	party_id_display_value: string | null;
	/** Phone — Contact number for this delivery. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	phone: string;
	/** Postal code — Postal or ZIP code. [varchar(255) NOT NULL] */
	postal_code: string;
	/** Recipient — Name the delivery is addressed to. [varchar(255) NOT NULL] */
	recipient_name: string;
	/** State / Province / Region — ISO 3166-2 subdivision code (e.g. US-CA, DE-BY). Required for US and Canadian tax. [varchar(255) NOT NULL] */
	subdivision_code: string;
	/** Tax ID — The ship-to VAT/ABN. Authoritative for tax determination. [varchar(255) NOT NULL] */
	tax_id: string;
	/** Tax ID type — Which scheme `tax_id` belongs to. [varchar(50) NOT NULL; logical: enum] */
	tax_id_type: string;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_answers record, as Rovexo\CbxCore\Catalog\Models\AnswersModel::getRecord() returns it. */
interface ConfigboxRecordAnswer {
	/** Custom field 1 (this question only) — Free-text slot scoped to this answer's use in this question. Not interpreted by ConfigBox; readable in templates and formulas as `assignment_custom_1`. [varchar(255) NOT NULL] */
	assignment_custom_1: string;
	/** Custom field 2 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_2`. [varchar(255) NOT NULL] */
	assignment_custom_2: string;
	/** Custom field 3 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_3`. [varchar(255) NOT NULL] */
	assignment_custom_3: string;
	/** Custom field 4 (this question only) — Free-text slot scoped to this answer's use in this question. Readable as `assignment_custom_4`. [varchar(255) NOT NULL] */
	assignment_custom_4: string;
	/** In stock — Whether this answer can currently be supplied. Availability is a SEPARATE axis from rules: an answer can pass every rule and still be unselectable because of this flag. The API reports the two independently as `applies` and `selectable`. [varchar(1) NOT NULL; logical: boolean] */
	available: string;
	/** Back in stock — Date this answer is expected to be available again, shown to customers while `available` is off. Informational - it does not switch availability back on by itself. [date NULL; applies when available in [1]] */
	availibility_date: string | null;
	/** Price calculation — Calculation producing this answer's price. Applies while `price_calculated` is 1 and takes the place of `price` entirely. [int unsigned NULL; references calculation; applies when price_calculated in [1]] */
	calcmodel: number | null;
	calcmodel_display_value: string | null;
	/** Recurring price calculation — Calculation producing this answer's recurring price. Applies while `price_recurring_calculated` is 1 and the product uses recurring pricing; takes the place of `price_recurring`. [int unsigned NULL; references calculation; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1] and price_recurring_calculated in [1]] */
	calcmodel_recurring: number | null;
	calcmodel_recurring_display_value: string | null;
	/** Weight calculation — Calculation producing this answer's weight. Overrides `weight` when set. [int unsigned NULL; references calculation] */
	calcmodel_weight: number | null;
	calcmodel_weight_display_value: string | null;
	/** Default answer — Whether the engine picks this answer automatically - on start when the question prefills, and whenever a rule's `behavior_on_activation` or `behavior_on_inconsistency` asks for the default. At most one answer per question should carry it. [varchar(1) NOT NULL; logical: boolean] */
	default: string;
	/** Description placement — How the answer's description is presented - inline beside it, or behind a tooltip. [varchar(50) NOT NULL; logical: enum] */
	desc_display_method: string;
	/** Description — Explanatory text shown with the answer, rendered inline or as a tooltip depending on `desc_display_method`. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** Block when out of stock — Whether an unavailable answer is unselectable or merely marked. Off lets a customer order it anyway. [varchar(1) NOT NULL; logical: boolean; applies when available in [1]] */
	disable_non_available: string;
	/** Rendering while inapplicable — Whether an answer whose rule does not hold is hidden entirely (`hide`), shown greyed out (`grey_out`), or treated like its question (`like_question`). New answers default to `grey_out`. Storefront only - the API always reports it with `applies:false`. [varchar(50) NOT NULL; logical: enum] */
	display_while_disabled: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Internal name — Stable identifier for this answer, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers. [varchar(255) NOT NULL] */
	internal_name: string;
	/** Global custom field 1 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_1`. [varchar(255) NOT NULL] */
	option_custom_1: string;
	/** Global custom field 2 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_2`. [varchar(255) NOT NULL] */
	option_custom_2: string;
	/** Global custom field 3 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_3`. [varchar(255) NOT NULL] */
	option_custom_3: string;
	/** Global custom field 4 — Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_4`. [varchar(255) NOT NULL] */
	option_custom_4: string;
	/** Global custom field 5 — Free-text slot carrying one value per active language. Readable as `option_custom_5`. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	option_custom_5: string | null;
	option_custom_5_de_DE: string;
	option_custom_5_en_GB: string;
	/** Global custom field 6 — Free-text slot carrying one value per active language. Readable as `option_custom_6`. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	option_custom_6: string | null;
	option_custom_6_de_DE: string;
	option_custom_6_en_GB: string;
	/** Answer Image — Not used in the built-in templates. You can use the data for custom templates. [varchar(255) NOT NULL] */
	option_image: string;
	option_image_href: string;
	option_image_path: string;
	/** Picker Image — Upload an image here and it will be shown instead of the radio button/checkbox. No effect on drop-down fields. [varchar(255) NULL; applies when question_type in [images]] */
	option_picker_image: string | null;
	option_picker_image_href: string;
	option_picker_image_path: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Price — Amount added to the configuration when this answer is selected, in the store's base currency and net of tax. Applies while `price_calculated` is 0; a calculated answer ignores it. [decimal(20,4) NOT NULL; applies when price_calculated not ['1']] */
	price: number;
	/** Price is calculated — Which set of one-off price fields applies. 0 (the default) prices the answer with the static `price` and its group overrides. 1 prices it with the `calcmodel` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel` on an existing answer - a calculation on an answer priced statically is stored but never runs. On a create it is inferred from the calculation sent. The recurring price has its own switch, `price_recurring_calculated`. [tinyint(1) unsigned NOT NULL; logical: boolean] */
	price_calculated: string;
	/** Price Calculation Overrides — Per customer group: a calculation that gives this answer's price in that group instead of `calcmodel`. [text NOT NULL; logical: json; only where CBX has the currencies and taxes (not in Magento); applies when price_calculated in [1]] */
	price_calculation_overrides: string;
	/** Price Overrides — Per customer group: a fixed price this answer has in that group instead of `price`. A group without an entry pays `price`. [text NOT NULL; logical: json; only where CBX has the currencies and taxes (not in Magento); applies when price_calculated not ['1']] */
	price_overrides: string;
	/** Recurring price — Amount added to the recurring (subscription) total when this answer is selected. Only used when the product has recurring pricing enabled, and only while `price_recurring_calculated` is 0. [decimal(20,4) NOT NULL; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1] and price_recurring_calculated not ['1']] */
	price_recurring: number;
	/** Recurring price is calculated — Which set of recurring price fields applies, independently of `price_calculated`. 0 (the default) prices the answer's recurring share with the static `price_recurring` and its group overrides. 1 prices it with the `calcmodel_recurring` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel_recurring` on an existing answer. On a create it is inferred from the calculation sent. Only meaningful when the product uses recurring pricing. [tinyint(1) unsigned NOT NULL; logical: boolean; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1]] */
	price_recurring_calculated: string;
	/** Recurring Price Calculation Overrides — Per customer group: a calculation that gives this answer's recurring price in that group instead of `calcmodel_recurring`. [text NOT NULL; logical: json; only where CBX has the currencies and taxes (not in Magento); applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1] and price_recurring_calculated in [1]] */
	price_recurring_calculation_overrides: string;
	/** Price Recurring Overrides — Per customer group: a fixed recurring price this answer has in that group instead of `price_recurring`. [text NOT NULL; logical: json; only where CBX has the currencies and taxes (not in Magento); applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1] and price_recurring_calculated not ['1']] */
	price_recurring_overrides: string;
	/** Enable this answer? — You can disable this answer temporarily. [int unsigned NOT NULL; logical: boolean] */
	published: string;
	/** Question — The question this answer belongs to. An answer cannot be moved between questions - create it under the target question instead. [int unsigned NOT NULL; form-required; references question] */
	question_id: number;
	question_id_display_value: string | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing: string | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_product_id: number | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_product_id_display_value: string | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_product_published: string | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_product_title: string | null;
	joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type: string | null;
	joinedby_question_id_to_questions_page_id: number | null;
	joinedby_question_id_to_questions_page_id_display_value: string | null;
	question_type: string | null;
	/** Visibility rule — Condition deciding whether this answer applies. Empty means it always applies. A question can apply while one of its answers does not, which is the case that most often needs explaining - `GET /configuratorpage/explainQuestion` reports both. [longtext NOT NULL; logical: json] */
	rules: string;
	/** Height — What this answer does to the height of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_height_calc` when one is set. [decimal(20,4) NOT NULL] */
	size_height: number;
	/** Height calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set. [int unsigned NULL; references calculation] */
	size_height_calc: number | null;
	size_height_calc_display_value: string | null;
	/** Length — What this answer does to the length of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_length_calc` when one is set. [decimal(20,4) NOT NULL] */
	size_length: number;
	/** Length calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set. [int unsigned NULL; references calculation] */
	size_length_calc: number | null;
	size_length_calc_display_value: string | null;
	/** Effect on the size — How the sides given here change the size of one piece: `adds` adds them to the product's size, `at_least` makes each side at least that long. All `adds` are applied before the largest `at_least`. [varchar(16) NOT NULL; logical: enum] */
	size_mode: string;
	/** Width — What this answer does to the width of one piece (see `size_mode`), in the store's length unit, used for shipping. Overridden by `size_width_calc` when one is set. [decimal(20,4) NOT NULL] */
	size_width: number;
	/** Width calculation — Calculation producing the number for this side, in the store's length unit. Takes the place of the fixed number when set. [int unsigned NULL; references calculation] */
	size_width_calc: number | null;
	size_width_calc_display_value: string | null;
	/** SKU — Stock keeping unit for the component this answer represents. Carried onto order lines, so it is what an ERP or fulfilment integration matches on. [varchar(60) NOT NULL] */
	sku: string;
	/** Title — The answer as the customer reads it, in the input and in summaries. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
	/** Visualization Image — This image will be inserted into the composite image once this answer gets selected. Please mind the stacking order value below. [varchar(255) NULL; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type in [composite]] */
	visualization_image: string | null;
	visualization_image_href: string;
	visualization_image_path: string;
	/** Image layer — Z-order of this answer's image in a layered product visualisation. Higher numbers draw on top. [int NOT NULL; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type in [composite]] */
	visualization_stacking: number;
	/** Reference price — Struck-through price shown beside the answer's price to indicate a reduction, whether that price is static or calculated. Display only - it never enters a total. Leave at 0 for no reduction. [decimal(20,4) NOT NULL] */
	was_price: number;
	/** Recurring reference price — Struck-through price shown beside the answer's recurring price. Display only; never enters a total. [decimal(20,4) NOT NULL; applies when joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1]] */
	was_price_recurring: number;
	/** Weight — Weight this answer contributes to the configuration, in the store's weight unit, used for shipping. Overridden by `calcmodel_weight` when one is set. [decimal(20,4) NOT NULL] */
	weight: number;
}

/** One #__cbx_calculations record, as Rovexo\CbxCore\Configurator\Models\CalculationsModel::getRecord() returns it. */
interface ConfigboxRecordCalculation {
	/** Calculation body — What the calculation computes, keyed by `type`: `{"formula": {"terms": [...]}}`, `{"matrix": {"rows": ..., "columns": ..., "lookup": ..., "cells": [...]}}` or `{"code": {"code": "A * 2", "questions": {"a": 11}}}`. NULL while there is none. Send it on a create to make the calculation complete in one request, or on an update to replace the body; leave it out to keep the body as it is. A refused body (a question of another product, a cell coordinate that is not an answer of the axis question, a code expression that does not parse) refuses the whole request with 422. Writing a `code` body needs the `code:manage` scope as well. [derived, a shape the property declares - see the JSON schema] */
	body: { formula?: { terms?: Array<{  }>; raw?: string; reason?: string }; matrix?: { rows?: { question?: number; calculation?: number } | null; columns?: { question?: number; calculation?: number } | null; lookup?: "exact" | "nextHigher" | "nextLower"; round?: number | null; multiplicator?: number; quantityQuestion?: number | null; multiplierCalculation?: number | null; cells?: Array<{ row?: number; column?: number; value: number | string }> }; code?: { code: string; questions?: { a?: number; b?: number; c?: number; d?: number } } } | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — Identifies the calculation in the admin and in the pickers on questions and answers. Not shown to customers. [varchar(255) NOT NULL; form-required] */
	name: string;
	/** Product — The product this calculation belongs to. A calculation can only be referenced by questions and answers of the same product. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Calculation type — Which body the calculation carries: `formula`, `matrix` or `code` - and so which key `body` takes. Changing the type discards the previous body. [varchar(50) NOT NULL; form-required; logical: enum] */
	type: string;
}

/** One #__cbx_calculation_codes record, as Rovexo\CbxCore\Configurator\Models\CalcCodesModel::getRecord() returns it. */
interface ConfigboxRecordCalculationCode {
	/** Code — The PHP expression evaluated to produce the result. Runs on the server for every price calculation, so keep it side-effect free. [text NOT NULL] */
	code: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Placeholder A — Question whose value is available in the code as placeholder A. [int unsigned NULL; references question] */
	question_id_a: number | null;
	question_id_a_display_value: string | null;
	/** Placeholder B — Question whose value is available in the code as placeholder B. [int unsigned NULL; references question] */
	question_id_b: number | null;
	question_id_b_display_value: string | null;
	/** Placeholder C — Question whose value is available in the code as placeholder C. [int unsigned NULL; references question] */
	question_id_c: number | null;
	question_id_c_display_value: string | null;
	/** Placeholder D — Question whose value is available in the code as placeholder D. [int unsigned NULL; references question] */
	question_id_d: number | null;
	question_id_d_display_value: string | null;
}

/** One #__cbx_calculation_matrices record, as Rovexo\CbxCore\Configurator\Models\CalcMatricesModel::getRecord() returns it. */
interface ConfigboxRecordCalculationMatrix {
	/** Calculated multiplier — Calculation producing the multiplier, used instead of the fixed `multiplicator` when set. [int unsigned NULL; references calculation] */
	calcmodel_id_multi: number | null;
	calcmodel_id_multi_display_value: string | null;
	/** Column calculation — Calculation supplying the column key instead of a question. [int unsigned NULL; references calculation] */
	column_calc_id: number | null;
	column_calc_id_display_value: string | null;
	/** Column question — Question supplying the column key, on a two-dimensional matrix. Leave empty for a one-dimensional lookup. [int unsigned NULL; references question] */
	column_question_id: number | null;
	column_question_id_display_value: string | null;
	/** Column axis type — What the columns are keyed by: the answers of a question, or a numeric interval read from one. [varchar(255) NOT NULL] */
	column_type: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Interval matching — How a value falling between two rows is resolved - to the row above or below. Only applies to interval axes. [varchar(50) NULL; logical: enum] */
	lookup_value: string | null;
	/** Multiplier — Fixed factor applied to the value looked up in the matrix. [decimal(20,5) NOT NULL] */
	multiplicator: number;
	/** Quantity question — Question whose value multiplies the looked-up result, for matrices priced per unit. [int unsigned NULL; references question] */
	multiquestionid: number | null;
	multiquestionid_display_value: string | null;
	/** Rounding step — Rounds the customer's input up to the nearest step before the lookup. 1 rounds to whole units. [int unsigned NULL] */
	round: number | null;
	/** Row calculation — Calculation supplying the row key instead of a question, when the axis is derived rather than chosen. [int unsigned NULL; references calculation] */
	row_calc_id: number | null;
	row_calc_id_display_value: string | null;
	/** Row question — Question supplying the row key. With answers, the row matches an answer id; without, the row is an interval matched against the customer's input. [int unsigned NULL; references question] */
	row_question_id: number | null;
	row_question_id_display_value: string | null;
	/** Row axis type — What the rows are keyed by: the answers of a question, or a numeric interval read from one. [varchar(255) NOT NULL] */
	row_type: string;
}

/** One #__cbx_carrier_accounts record, as Rovexo\CbxCore\Sales\Models\CarrierAccountsModel::getRecord() returns it. */
interface ConfigboxRecordCarrierAccount {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Active — Whether the checkout and quotes ask this account for prices. [varchar(1) NOT NULL; logical: boolean] */
	is_active: string;
	/** Test mode — Whether the carrier's test system is asked. Its prices are not real. [varchar(1) NOT NULL; logical: boolean] */
	is_test: string;
	/** Markup per order — Added once per order after the percentage, net, in the store's base currency. [decimal(20,4) NOT NULL] */
	markup_fixed: number;
	/** Markup in percent — Added to the carrier's price; negative for a discount. [decimal(10,4) NOT NULL] */
	markup_percent: number;
	/** Carrier module — Which module asks for prices: `usps`, `canadapost`, `easypost`, `sendcloud`, or one the store added. The module's own settings are posted as `carriersetting_<module>_<field>`. [varchar(60) NOT NULL; form-required; logical: enum] */
	module_key: string;
	/** Ordering — The place of the account among the others. [int NOT NULL] */
	ordering: number;
	/** Services offered — The carrier's service codes offered to buyers, one per line. Empty for all. [text NULL] */
	services: string | null;
	/** Settings — The module's settings together. Write-only: post the fields as `carriersetting_<module>_<field>` instead. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	settings: string | null;
	/** Tax class — Tax class applied to the carrier's prices. [int unsigned NULL; references tax-class] */
	taxclass_id: number | null;
	taxclass_id_display_value: string | null;
	/** Title — How the account is named in the back office. Buyers do not see it. [varchar(200) NOT NULL; form-required] */
	title: string;
}

/** One #__cbx_chat_conversations record, as Rovexo\CbxCore\Assistant\Models\ChatConversationsModel::getRecord() returns it. */
interface ConfigboxRecordChatConversation {
	/** Reached the cart — Whether the configuration was added to the cart during or after the conversation. [varchar(1) NOT NULL; logical: boolean] */
	added_to_cart: string;
	/** Configuration — The cart position the conversation was advising on. [int unsigned NULL] */
	cart_position_id: number | null;
	/** Started — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Errors — Failures raised while answering. [int unsigned NOT NULL] */
	error_count: number;
	/** Check findings — How many things the store's own checks noticed in an AI agent's session (answers that do not add up, missing fields, signs of being lost). Zero for conversations with visitors. [int unsigned NOT NULL] */
	finding_count: number;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** In the cart since — When the configuration the conversation is about entered the cart, whoever pressed the button (UTC). `added_to_cart` says that the assistant did it. [datetime NULL] */
	in_cart_at: string | null;
	/** Analysis — Review written by the analysis pass over this conversation. [mediumtext NULL] */
	lessons_learned: string | null;
	/** Analysed on — When the analysis pass last ran over this conversation. [datetime NULL] */
	lessons_learned_at: string | null;
	/** Lessons learned, structured — The review as a JSON document: `{"version": 1, "summary": "…", "findings": {"<category>": [{"headline": "…", "detail": "…", "quote": "…"}]}}`. The categories are the recommendation stakeholders (`catalog`, `product-owner`, `developers`, `vendor`, `team`); a category without findings is absent, `quote` is the visitor's own words and absent when there are none. Null on conversations analysed before 3.8.51, which carry the prose in `lessons_learned` only. [mediumtext NULL] */
	lessons_structured: string | null;
	/** Model — Language model that generated the replies. [varchar(64) NOT NULL] */
	model: string;
	/** Page — URL the conversation took place on. [varchar(1024) NOT NULL] */
	page_url: string;
	/** Persona — Which advisor persona answered. [varchar(20) NOT NULL] */
	persona: string;
	/** Product — The product being configured while the conversation ran. [int unsigned NULL; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Reference — Public identifier for the conversation, in the form `CADV-…`. Made for other logs to point at. [varchar(255) NOT NULL; form-required] */
	reference: string;
	/** Refusals — Times the advisor declined to do something it was asked. [int unsigned NOT NULL] */
	refusal_count: number;
	/** Failed review attempts — How often the review of this conversation failed since its last turn. After a few attempts the scheduled analysis no longer tries. Zero once a review is stored. [int unsigned NOT NULL] */
	review_attempts: number;
	/** Reason of the failed review — cut-off (the answer reached its length limit without a review), empty (the answer held no review), provider (the AI provider refused this request or sent nothing usable) or outage (the provider was down or took no requests; not counted as an attempt). [varchar(20) NULL] */
	review_error: string | null;
	/** Detail of the failed review — The provider and its answer in short, for example "Anthropic, HTTP 400". [varchar(255) NULL] */
	review_error_detail: string | null;
	/** Last failed review — When the review last failed (UTC). Empty when the last review succeeded or none was tried. A failure from before the last activity no longer counts. [datetime NULL] */
	review_failed_at: string | null;
	/** Satisfaction — Rating the customer left, when they left one. [varchar(20) NULL] */
	satisfaction: string | null;
	/** Satisfaction note — Free-text comment left with the rating. [varchar(500) NULL] */
	satisfaction_note: string | null;
	/** Selections made — Configuration changes the advisor made on the customer's behalf. [int unsigned NOT NULL] */
	selection_count: number;
	/** Changes that did not stick — Selections the engine accepted but that were not in place when the tool read the configuration back. [int unsigned NOT NULL] */
	stuck_count: number;
	/** Input tokens — Tokens sent to the model across the conversation. [int unsigned NOT NULL] */
	tokens_in: number;
	/** Output tokens — Tokens returned by the model across the conversation. [int unsigned NOT NULL] */
	tokens_out: number;
	/** Turns — Number of exchanges in the conversation. [int unsigned NOT NULL] */
	turn_count: number;
	/** Ignored cues — Turns where the server resolved what to act on and the advisor did nothing with it. [int unsigned NOT NULL] */
	unacted_cue_count: number;
	/** Unfulfilled requests — Requests the advisor could not act on. [int unsigned NOT NULL] */
	unfulfilled_count: number;
	/** Last Activity — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** Customer — The logged-in customer, when there was one. [int unsigned NULL] */
	user_id: number | null;
	/** Wishes recorded — Customer requests captured that the product could not satisfy. [int unsigned NOT NULL] */
	wish_count: number;
}

/** One #__cbx_chat_events record, as Rovexo\CbxCore\Assistant\Models\ChatEventsModel::getRecord() returns it. */
interface ConfigboxRecordChatEvent {
	/** Accepted — Whether the engine accepted the change. [varchar(1) NULL; logical: boolean] */
	accepted: string | null;
	/** Category — Grouping used when the journal is analysed. [varchar(64) NULL] */
	category: string | null;
	/** Conversation — The conversation this event belongs to. [int unsigned NULL; form-required; references chat-conversation] */
	conversation_id: number | null;
	conversation_id_display_value: string | null;
	/** Detail — Free-text detail, for diagnosis. [mediumtext NULL] */
	detail: string | null;
	/** Event type — What happened - a tool call, a refusal, a selection, an error. [varchar(32) NOT NULL; form-required; logical: enum] */
	event_type: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Outcome — How the event resolved. [varchar(255) NULL] */
	outcome: string | null;
	/** Payload — Raw event data, as JSON. [mediumtext NULL] */
	payload: string | null;
	/** Previous value — The readable form of the value that was set before. [varchar(255) NULL] */
	previous_output_value: string | null;
	/** Previous selection — The value that was set before. [varchar(255) NULL] */
	previous_selection: string | null;
	/** Question — The question involved, where the event concerns one. [int unsigned NULL; references question] */
	question_id: number | null;
	question_id_display_value: string | null;
	/** Round — Which model round within the turn raised this event. [int unsigned NOT NULL] */
	round: number;
	/** Selection — The value the advisor tried to set. [varchar(255) NULL] */
	selection: string | null;
	/** Tool — Which advisor tool ran, for tool-call events. [varchar(64) NULL] */
	tool_name: string | null;
	/** Turn — The exchange this event was raised during. [int unsigned NULL; form-required; references chat-turn] */
	turn_id: number | null;
	turn_id_display_value: string | null;
}

/** One #__cbx_chat_outreach record, as Rovexo\CbxCore\Assistant\Models\ChatOutreachesModel::getRecord() returns it. */
interface ConfigboxRecordChatOutreach {
	/** Body — The message exactly as it went out - edits included. [mediumtext NULL] */
	body: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Sent at — When the email was dispatched. [datetime NULL] */
	sent_at: string | null;
	/** Sent to — The recipient address, as configured at send time. [varchar(255) NOT NULL; form-required] */
	sent_to: string;
	/** Recipient name — The contact name, as configured at send time. [varchar(255) NOT NULL] */
	sent_to_name: string;
	/** Stakeholder — Which audience the email addressed. [varchar(32) NOT NULL; form-required] */
	stakeholder: string;
	/** Subject — The subject line as approved by the sender. [varchar(255) NOT NULL; form-required] */
	subject: string;
}

/** One #__cbx_chat_recommendations record, as Rovexo\CbxCore\Assistant\Models\ChatRecommendationsModel::getRecord() returns it. */
interface ConfigboxRecordChatRecommendation {
	/** Assigned to (user id) — Platform user id of the account working on it - NULL while unassigned. Writing it hands the recommendation over like the back office does: the assignee is e-mailed and sees it in their dashboard, and the history gets a row. The assignee may set it in progress, ready for review and add notes. [int unsigned NULL] */
	assigned_to_id: number | null;
	/** Assignee name — Display name of the assignee, denormalized so it survives account deletion. [varchar(255) NOT NULL] */
	assigned_to_name: string;
	/** Blocks purchases — Whether the evidence shows a visitor failing to buy because of this. [varchar(1) NOT NULL; logical: boolean] */
	blocks_purchase: string;
	/** Body — What is wrong or missing, why it matters, and what acting on it looks like. [mediumtext NULL] */
	body: string | null;
	/** Created at — When the recommendation was opened. [datetime NULL] */
	created_at: string | null;
	/** Created by (user id) — The platform user id of the person who wrote it by hand; NULL for one the conversation analysis wrote. Either kind behaves the same in the workflow. [int unsigned NULL] */
	created_by_id: number | null;
	/** Created by (name) — The display name of who wrote it by hand, kept when the account is deleted. Empty for the analysis. [varchar(255) NOT NULL] */
	created_by_name: string;
	/** Customer question — A representative visitor ask, near-verbatim. [varchar(500) NULL] */
	customer_question: string | null;
	/** Deadline — The day it should be done by (YYYY-MM-DD, the store's calendar), NULL for none. Past it while still open, in progress or ready for review, it is overdue: the assignee and the supervisor get a daily reminder. [date NULL] */
	deadline: string | null;
	/** Developer brief — Self-contained brief for a developer or AI coding agent, where the recommendation is a defect. [mediumtext NULL] */
	dev_brief: string | null;
	/** Effect — How much fixing this helps visitors, 1-5. [tinyint unsigned NOT NULL] */
	effect: number;
	/** Effort — How much work it looks like, 1-5. [tinyint unsigned NOT NULL] */
	effort: number;
	/** Evidence notes — For one written by hand: what it is based on, in the author's words (a phone call, a support ticket). The analysis' evidence - the visitors' quotes - is the chat-recommendation-evidence entity. [text NULL] */
	evidence_notes: string | null;
	/** First seen at — When evidence first raised this recommendation. [datetime NULL] */
	first_seen_at: string | null;
	/** Fix complexity — What fixing takes: config, catalog-content, prompt, tool, api or major. [varchar(32) NULL] */
	fix_complexity: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Last evidenced at — When evidence last arrived - fresh evidence on a completed recommendation reopens it (see reopened_at). [datetime NULL] */
	last_evidenced_at: string | null;
	/** Last reminded at — When the assignee was last reminded of the passed deadline (at most once a day). Read-only in practice; written by the reminders. [datetime NULL] */
	last_reminded_at: string | null;
	/** Occurrences — How many conversations evidence this recommendation. [int unsigned NOT NULL] */
	occurrences: number;
	/** Payoff — Effect divided by effort - the ranking key. Higher = do first. [decimal(5,2) NOT NULL] */
	ratio: number;
	/** Reopened at — When visitors hit it again after it was completed, which put it back to open. NULL when that never happened. [datetime NULL] */
	reopened_at: string | null;
	/** Root cause — Slug shared by recommendations that stem from the same underlying cause. [varchar(64) NULL] */
	root_cause: string | null;
	/** Severity — low, medium or high - set for defects. [varchar(20) NULL] */
	severity: string | null;
	/** Stakeholder — Who can act on this recommendation - each value maps to a configured contact. [varchar(32) NOT NULL; form-required; logical: enum] */
	stakeholder: string;
	/** Status — The workflow (3.8.290): open, in_progress, ready_for_review, completed, dismissed. Writing it runs the workflow like the back office does: who may set which status is checked against the token's user (assignee, supervisor, audience recipients), dismissing needs a `status_note`, the history gets a row, the people concerned are e-mailed and the webhook recommendation.status_changed fires. Before 3.8.290: done (now completed), sent and regressed (now open). [varchar(20) NOT NULL; logical: enum] */
	status: string;
	/** Status changed at — When the status last changed. [datetime NULL] */
	status_changed_at: string | null;
	/** Status note — Why the status changed - the resolution or dismissal reason. [text NULL] */
	status_note: string | null;
	/** Status source — Who changed the status last: admin, agent or reconciler. [varchar(20) NULL] */
	status_source: string | null;
	/** Area — Subsystem the fix lands in: prompt, tools, api, ui or catalog. [varchar(32) NULL] */
	tag: string | null;
	/** Title — One actionable line naming the problem or opportunity. [varchar(255) NOT NULL; form-required] */
	title: string;
	/** Updated at — When the row last changed. [datetime NULL] */
	updated_at: string | null;
	/** Vendor review — For the software vendor's recommendations while the automatic relay (`ai_vendor_relay`) is off: pending (waits for the supervisor or the vendor reviewer to read, edit and send it), sent (sent by hand after review), dismissed (kept from the vendor). NULL: not reviewed - sent by the automatic relay, or not addressed to the vendor. Sending is the back office's task, not an API write. [varchar(16) NULL; logical: enum] */
	vendor_review: string | null;
	/** Vendor reviewed at — When it was sent to the software vendor or kept from them (UTC). [datetime NULL] */
	vendor_reviewed_at: string | null;
	/** Vendor reviewed by — Who sent it to the software vendor or kept it from them, by name. [varchar(255) NOT NULL] */
	vendor_reviewed_by_name: string;
}

/** One #__cbx_chat_recommendation_evidence record, as Rovexo\CbxCore\Assistant\Models\ChatRecommendationEvidenceModel::getRecord() returns it. */
interface ConfigboxRecordChatRecommendationEvidence {
	/** Conversation — The journal row, while it still exists - NULL once retention pruning deleted it. [int unsigned NULL; references chat-conversation] */
	conversation_id: number | null;
	conversation_id_display_value: string | null;
	/** Conversation reference — The CADV-… id - durable even after the conversation is retention-pruned. [varchar(32) NOT NULL; form-required] */
	conversation_ref: string;
	/** Created at — When the evidence was attached. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Note — What this conversation showed, in the analysis's words. [text NULL] */
	note: string | null;
	/** Visitor quote — What the visitor actually said, captured when the evidence was attached. [text NULL] */
	quote: string | null;
	/** Recommendation — The recommendation this conversation backs. [int unsigned NULL; form-required; references chat-recommendation] */
	recommendation_id: number | null;
	recommendation_id_display_value: string | null;
}

/** One #__cbx_chat_recommendation_notes record, as Rovexo\CbxCore\Assistant\Models\ChatRecommendationNotesModel::getRecord() returns it. */
interface ConfigboxRecordChatRecommendationNote {
	/** Created at — When the note was written. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Note — The note text, as the team member wrote it. [text NULL] */
	note: string | null;
	/** Recommendation — The recommendation this note discusses. [int unsigned NULL; form-required; references chat-recommendation] */
	recommendation_id: number | null;
	recommendation_id_display_value: string | null;
	/** Author user id — Platform user id of the author; 0 when the platform had none to give. [int unsigned NOT NULL] */
	user_id: number;
	/** Author name — Display name of the author, denormalized so the thread survives account deletion. [varchar(255) NOT NULL] */
	user_name: string;
}

/** One #__cbx_chat_turns record, as Rovexo\CbxCore\Assistant\Models\ChatTurnsModel::getRecord() returns it. */
interface ConfigboxRecordChatTurn {
	/** Conversation — The conversation this exchange belongs to. [int unsigned NULL; form-required; references chat-conversation] */
	conversation_id: number | null;
	conversation_id_display_value: string | null;
	/** Time — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Duration — Time taken to answer, in milliseconds. [int unsigned NOT NULL] */
	duration_ms: number;
	/** Error — Failure raised while answering, when one was. [text NULL] */
	error: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** State note — The state note the server put in front of the model for this turn. [mediumtext NULL] */
	prompt_note: string | null;
	/** Advisor reply — What the advisor answered. [mediumtext NULL] */
	reply: string | null;
	/** Selections after — Configuration state after this exchange, as JSON. [mediumtext NULL] */
	selections_after: string | null;
	/** Selections before — Configuration state before this exchange, as JSON. [mediumtext NULL] */
	selections_before: string | null;
	/** Surface — Where the customer was: the configurator, or the cart. [varchar(16) NULL] */
	surface: string | null;
	/** Input tokens — Tokens sent to the model for this exchange. [int unsigned NOT NULL] */
	tokens_in: number;
	/** Output tokens — Tokens returned by the model for this exchange. [int unsigned NOT NULL] */
	tokens_out: number;
	/** Customer message — What the customer wrote. [mediumtext NULL] */
	visitor_message: string | null;
}

/** One #__cbx_cities record, as Rovexo\CbxCore\Store\Models\CitiesModel::getRecord() returns it. */
interface ConfigboxRecordCity {
	/** Name — The city or town name. [varchar(255) NOT NULL; form-required] */
	city_name: string;
	/** County — The county this city belongs to. [int unsigned NOT NULL; form-required; references county] */
	county_id: number;
	county_id_display_value: string | null;
	county_name: string | null;
	joinedby_county_id_to_counties_joinedby_state_id_to_states_country_id: number | null;
	joinedby_county_id_to_counties_joinedby_state_id_to_states_country_id_display_value: string | null;
	joinedby_county_id_to_counties_joinedby_state_id_to_states_country_name: string | null;
	joinedby_county_id_to_counties_name: string | null;
	joinedby_county_id_to_counties_state_id: number | null;
	joinedby_county_id_to_counties_state_id_display_value: string | null;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_1: string;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_2: string;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_3: string;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_4: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	tax2_compound_tcr_1: string | null;
	tax2_name_tcr_1: string | null;
	tax2_rate_tcr_1: string | null;
	tax_code_tcr_1: string | null;
	tax_name_tcr_1: string | null;
	tax_rate_tcr_1: string | null;
}

/** One #__cbx_company record, as Rovexo\CbxCore\Customer\Models\CompanyModel::getRecord() returns it. */
interface ConfigboxRecordCompany {
	/** Street — First line of the company's address. [varchar(255) NULL] */
	address_line1: string | null;
	/** Address line 2 — Second line of the company's address. [varchar(255) NULL] */
	address_line2: string | null;
	/** AI agent use — The company's (or sales partner's) level in the decision whether an AI agent may act for its people: `inherit` - as the levels above say (the store setting `agent_access_company` or `agent_access_partners`, then the customer group's `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. Each person's own `agent_use` can say otherwise; the most specific level that is not `inherit` decides. Read only while the company is approved. [varchar(16) NULL; logical: enum] */
	agent_access: string | null;
	/** Application note — Asked of a person who requests a sales partner account; their answer is kept with the request. Not used on the company record. [varchar(255) NULL] */
	application_note: string | null;
	/** Added at — When the store added the company (UTC). [datetime NULL] */
	applied_at: string | null;
	/** Buyer reference — EN 16931 BT-10: the reference the company wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own. [varchar(255) NULL] */
	buyer_reference: string | null;
	/** Change requested — Read-only. 1 while the sales partner has asked to change its company details and the store has not decided yet; the request itself is decided in the company form (saving applies it) or declined. [tinyint(1) NOT NULL; logical: enum] */
	change_requested: string;
	/** City — City of the company's address. [varchar(255) NULL] */
	city: string | null;
	/** Commission — The partner's commission, as a percentage of the net value of what it sells. Empty = the store's default. A product's own percentage wins over this one; a `sales-partner-product` row wins over both. [decimal(5,2) NULL; applies when company_type in [sales_partner] and override_commission in [1]] */
	commission_percent: number | null;
	/** Company e-mail — The company's general e-mail address. The welcome e-mail goes here too. [varchar(255) NULL] */
	company_email: string | null;
	/** Company name — The company's name, as it is printed on its quotes and orders. [varchar(255) NOT NULL; form-required] */
	company_name: string;
	/** Company phone — The company's phone number. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL] */
	company_phone: string | null;
	/** Company type — What the company is to the store: `direct_customer` buys for itself, `sales_partner` sells the store's products on. The partner settings (partner code, pricing mode, customer disclosure, commission, overage, product rates, regional sales manager, territories) only mean something for a `sales_partner`; they are ignored for a `direct_customer`. [varchar(16) NOT NULL; form-required; logical: enum] */
	company_type: string;
	/** Contact first name — First name of the person the store talks to at the company. [varchar(255) NULL] */
	contact_first_name: string | null;
	/** Contact last name — Last name of the person the store talks to at the company. [varchar(255) NULL] */
	contact_last_name: string | null;
	/** Contact position — The contact person's position at the company. [varchar(255) NULL] */
	contact_role: string | null;
	/** Country — Country of the company's address, as a two-letter ISO code (AT, DE, …). [varchar(255) NULL] */
	country_code: string | null;
	/** Country (reference) — The country of the company's address, as the id of a country in the store's list. Kept in step with `country_code`: set either one. [int unsigned NULL; references country] */
	country_id: number | null;
	/** County — The county of the company's address, as the id of a county of the chosen state. Only where the store keeps counties for that state. [int unsigned NULL; references county] */
	county_id: number | null;
	/** Created at — When the record was created (UTC). [datetime NULL] */
	created_at: string | null;
	/** Customer disclosure — Whether the partner must name the customer a document is for: `required`, `optional` (it may raise documents for a customer it does not disclose), or `inherit` (the store's setting). [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]] */
	customer_disclosure: string;
	/** Customer group — The customer group everybody who signs in for the company gets, which decides their prices. REQUIRED for a `sales_partner`: creating or updating one without a group is refused. Optional for a `direct_customer`: empty leaves each person in the group of their own account. [int unsigned NULL; references customer-group] */
	customer_group_id: number | null;
	/** Status changed at — When the store last changed the status (UTC). [datetime NULL] */
	decided_at: string | null;
	/** Decided by — The host user id of whoever last changed the status. Empty when done from the CLI or with an API key. [int unsigned NULL] */
	decided_by_user_id: number | null;
	/** Message to the suspended company — The store's message to a suspended sales partner: its employees see it in the storefront partner area (and get it as `messageFromStore` from the storefront tools) while the company is `suspended`. No e-mail is sent. Cleared when the status goes back to `approved`. [varchar(255) NULL; applies when company_type in [sales_partner] and status in [suspended]] */
	decision_note: string | null;
	/** What employees see — What the partner's employees (not its supervisors) see: `own` (the quotes and orders they raised or bought themselves), `all` (every document of the partner), `inherit` (the store setting `partner_employee_visibility`). Partners that existed before 3.8.265 were set to `all`. [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]] */
	employee_visibility: string;
	/** Address fingerprint — A hash of the address the coordinates were looked up for; a changed address is looked up again. Read-only. [char(40) NULL] */
	geo_hash: string | null;
	/** Coordinates from — How `latitude` and `longitude` came about: `manual` (entered - kept when the address changes), `osm` or `google` (looked up from the address), empty while there are none. Read-only. [varchar(16) NULL] */
	geo_source: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Latitude — Latitude of the partner's pin on the dealer locator, in decimal degrees (WGS 84). Looked up from the address on saving unless set together with `longitude`; a pair that was set is kept (`geo_source` `manual`). Send both empty to have them looked up again. [decimal(9,6) NULL; applies when company_type in [sales_partner]] */
	latitude: number | null;
	/** Shown on the dealer locator — Whether the sales partner is listed on the storefront dealer locator (`1`, default) or left off it (`0`). Only approved (not suspended) sales partners are listed either way, and only while the store has the dealer locator switched on. [tinyint(1) unsigned NOT NULL; logical: boolean; applies when company_type in [sales_partner]] */
	locator_listed: string;
	/** Logo — The sales partner's logo, shown on its details in the storefront dealer locator. The file name of the original upload; the resized copy the locator shows (at most 480 x 240 pixels, WebP) is `logo_locator_href`. [varchar(255) NULL; applies when company_type in [sales_partner]] */
	logo: string | null;
	logo_href: string;
	logo_locator_href: string;
	logo_locator_path: string;
	logo_path: string;
	/** Longitude — Longitude of the partner's pin on the dealer locator, in decimal degrees (WGS 84). See `latitude`. [decimal(9,6) NULL; applies when company_type in [sales_partner]] */
	longitude: number | null;
	/** May place orders — Whether the partner can place orders and accept quotes. When off it can only raise quotes. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]] */
	may_place_orders: string;
	/** Overage share — The share of the overage (what the partner sells for above the store's price) that the partner keeps, as a percentage. Empty = the store's default. Same precedence as the commission. [decimal(5,2) NULL; applies when company_type in [sales_partner] and override_overage in [1]] */
	overage_percent: number | null;
	/** Own commission — Whether the partner has a commission of its own (`commission_percent`). Off, the store's default applies. Turned on by itself when a percentage is sent without it. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]] */
	override_commission: string;
	/** Own overage share — Whether the partner has an overage share of its own (`overage_percent`). Off, the store's default applies. Turned on by itself when a percentage is sent without it. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]] */
	override_overage: string;
	/** Partner code — The store's own code for the company (its ERP or contract number). Unique among the sales partners; empty when the store does not use codes. [varchar(64) NULL; applies when company_type in [sales_partner]] */
	partner_code: string | null;
	/** May change prices for its customers — The sales partner's own level in whether it may set what it charges its customers per quote line: `inherit` - its customer group's `partner_line_prices`, else the store setting; `allow`; `deny`. The most specific level that is not `inherit` decides. Read for sales partners only. [varchar(16) NULL; logical: enum; applies when company_type in [sales_partner]] */
	partner_line_prices: string | null;
	/** Company party — The organization party that stands for the company on quotes and orders. Created with the record; its people are the parties that work at it. Read-only. [int unsigned NULL] */
	party_id: number | null;
	/** Postal code — Postal code of the company's address. [varchar(255) NULL] */
	postal_code: string | null;
	/** Preferred currency — ID of the currency (GET /currencies) the company's people see prices and new quotes in; null for the store's default currency. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`. [int unsigned NULL] */
	preferred_currency_id: number | null;
	/** Quote pricing — How this partner's quotes get their prices: `auto` (calculated at once), `on_request` (released by the store), `inherit` (the customer group's `quote_pricing_mode`, else the store's setting). [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]] */
	pricing_mode: string;
	/** Regional sales manager — The regional sales manager who looks after the partner (see regional-sales-manager). Empty = nobody is assigned yet. [int unsigned NULL; references regional-sales-manager; applies when company_type in [sales_partner]] */
	regional_sales_manager_id: number | null;
	regional_sales_manager_id_display_value: string | null;
	/** Registration number — The company's number in its commercial register. [varchar(255) NULL] */
	registration_number: string | null;
	/** Sales region — The region or market the company sells in. [varchar(255) NULL; applies when company_type in [sales_partner]] */
	sales_region: string | null;
	/** State or province — The state or province of the company's address, as the id of a state of the chosen country. Empty when the country has none or none was chosen. [int unsigned NULL; references state] */
	state_id: number | null;
	/** Status — Whether the company is active (`approved`) or paused (`suspended`). Only the employees of an active partner can keep customers and raise documents for them. A company is not applied for or approved - the store keeps it; what is approved is each employee. Writing a new status stamps `decided_at` and fires the `partner.decided` webhook. [varchar(16) NOT NULL; logical: enum] */
	status: string;
	/** VAT ID — The company's VAT identification number. [varchar(255) NULL] */
	tax_id: string | null;
	/** Sales territories — The sales partner's territories, as a list of codes: a two-letter ISO country code for a whole country (`AT`), an ISO 3166-2 code for a state or province (`AT-7`, `US-CA`). Writing the list replaces the partner's territories; leaving the field out keeps them. Ignored for a `direct_customer` and while the store has sales territories switched off. An overlap with another partner is allowed. [derived, a shape the property declares - see the JSON schema; applies when company_type in [sales_partner]] */
	territories: Array<string>;
	/** Updated at — When the record was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
	/** Website — The company's website. [varchar(255) NULL] */
	website: string | null;
	/** Welcome e-mail sent at — When the welcome e-mail last went out (UTC). Empty when none was sent. [datetime NULL] */
	welcome_sent_at: string | null;
}

/** One #__cbx_connectors record, as Rovexo\CbxCore\Store\Models\ConnectorsModel::getRecord() returns it. */
interface ConfigboxRecordConnector {
	/** Runs after — Which system event the connector fires on. [varchar(1) NOT NULL; logical: boolean] */
	after_system: string;
	/** Connector File — The PHP file of this connector, in the customization folder `custom_observers`. It runs on the store events the connector listens to. [varchar(255) NOT NULL] */
	file: string;
	file_path: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — Identifies the connector in the admin. [varchar(255) NOT NULL] */
	name: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [int unsigned NOT NULL; logical: boolean] */
	published: string;
}

/** One #__cbx_countries record, as Rovexo\CbxCore\Store\Models\CountriesModel::getRecord() returns it. */
interface ConfigboxRecordCountry {
	/** ISO alpha-2 — ISO 3166-1 alpha-2 code, e.g. `DE`. What addresses store. [varchar(2) NOT NULL; form-required] */
	country_2_code: string;
	/** ISO alpha-3 — ISO 3166-1 alpha-3 code, e.g. `DEU`. [varchar(255) NOT NULL; form-required] */
	country_3_code: string;
	/** Name — The country's name as shown to customers. [varchar(64) NOT NULL; form-required] */
	country_name: string;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_1: string;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_2: string;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_3: string;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_4: string;
	/** Custom translatable field 1 — Free-text slot carrying one value per active language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	custom_translatable_1: string | null;
	custom_translatable_1_de_DE: string;
	custom_translatable_1_en_GB: string;
	/** Custom translatable field 2 — Free-text slot carrying one value per active language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	custom_translatable_2: string | null;
	custom_translatable_2_de_DE: string;
	custom_translatable_2_en_GB: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** In EU VAT area — Whether the country is inside the EU VAT area. Drives reverse-charge determination, which is why it does not simply follow EU membership - some territories differ. [varchar(1) NOT NULL; logical: boolean] */
	in_eu_vat_area: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	tax2_compound_tcr_1: string | null;
	tax2_name_tcr_1: string | null;
	tax2_rate_tcr_1: string | null;
	tax_code_tcr_1: string | null;
	tax_name_tcr_1: string | null;
	tax_rate_tcr_1: string | null;
	/** Time zone — IANA time zone name for customers whose address is in this country (unless their state has one, or they chose their own). Empty: the country's only zone, if it has exactly one. [varchar(64) NULL; logical: enum] */
	timezone: string | null;
	/** VAT free — Whether sales to this country are exempt from VAT. [varchar(1) NOT NULL; logical: boolean] */
	vat_free: string;
	/** Zones — The zones this country belongs to, as `zone` ids. [derived array of assigned ids, from the xref table; references zone] */
	zones: number[];
}

/** One #__cbx_counties record, as Rovexo\CbxCore\Store\Models\CountiesModel::getRecord() returns it. */
interface ConfigboxRecordCounty {
	/** Name — The county or district name. [varchar(255) NOT NULL; form-required] */
	county_name: string;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_1: string;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_2: string;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_3: string;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL] */
	custom_4: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** State — The state this county belongs to. [int unsigned NOT NULL; form-required; references state] */
	state_id: number;
	state_id_display_value: string | null;
	joinedby_state_id_to_states_country_id: number | null;
	joinedby_state_id_to_states_country_id_display_value: string | null;
	joinedby_state_id_to_states_country_name: string | null;
	name: string | null;
	tax2_compound_tcr_1: string | null;
	tax2_name_tcr_1: string | null;
	tax2_rate_tcr_1: string | null;
	tax_code_tcr_1: string | null;
	tax_name_tcr_1: string | null;
	tax_rate_tcr_1: string | null;
}

/** One #__cbx_currencies record, as Rovexo\CbxCore\Pricing\Models\CurrenciesModel::getRecord() returns it. */
interface ConfigboxRecordCurrency {
	/** Base currency — Whether this is the currency prices are stored in. Exactly one currency carries it. [varchar(1) NOT NULL; logical: boolean] */
	base: string;
	/** ISO code — ISO 4217 code, e.g. `EUR`. Used when a document records its currency. [varchar(10) NOT NULL; form-required] */
	code: string;
	/** Default currency — Whether this is the currency shown to a customer who has not chosen one. [varchar(1) NOT NULL; logical: boolean] */
	default: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Exchange rate — Rate against the store's base currency. Prices are stored in the base currency and converted for display, so changing this re-prices the storefront but never rewrites a document. [decimal(10,5) unsigned NOT NULL; form-required] */
	multiplicator: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [int NOT NULL; logical: boolean] */
	published: string;
	/** Symbol — Symbol used when formatting amounts, e.g. `€`. [varchar(255) NOT NULL; form-required] */
	symbol: string;
	/** Name — The currency's name as shown to customers. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_users record, as Rovexo\CbxCore\Customer\Models\CustomersModel::getRecord() returns it. */
interface ConfigboxRecordCustomer {
	/** AI agent use — The customer's own level in the decision whether an AI agent (a connected assistant, a machine client, a PunchOut account) may act for them: `inherit` - as the levels above say (the store setting for the customer's kind `agent_access_personal` / `agent_access_company` / `agent_access_partners`, then the customer group's `agent_access`, then the company's or sales partner's `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The most specific level that is not `inherit` decides. Before 3.8.95 the values were `default`, `enabled` and `blocked`; they are still accepted and read as `inherit`, `everyone` and `none`. Takes effect on the agent's next call; connections are not ended. [varchar(16) NOT NULL; logical: enum] */
	agent_use: string;
	/** Billing address line 1 — Street and number for the invoice. [varchar(255) NOT NULL] */
	billing_address_line_1: string;
	/** Billing address line 2 — Additional billing address line. [varchar(255) NOT NULL] */
	billing_address_line_2: string;
	/** Billing city — City name for the invoice, as free text. [varchar(255) NOT NULL] */
	billing_city: string;
	/** Billing city record — Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `billing_city`. [int unsigned NULL; references city] */
	billing_city_id: number | null;
	billing_city_id_display_value: string | null;
	/** Billing company — Company name on the invoice. [varchar(255) NOT NULL] */
	billing_company_name: string;
	/** Billing Country — The country of the billing address (a `country` id). [int unsigned NULL; form-required; references country] */
	billing_country_id: number | null;
	/** Billing County — The county of the billing address (a `county` id). Empty where the state has none. [int unsigned NULL; references county] */
	billing_county_id: number | null;
	/** Billing email — Contact email for invoicing. [varchar(255) NOT NULL; form-required] */
	billing_email: string;
	/** Billing first name — First name on the invoice. [varchar(255) NOT NULL; form-required] */
	billing_first_name: string;
	/** Billing last name — Last name on the invoice. [varchar(255) NOT NULL; form-required] */
	billing_last_name: string;
	/** Billing phone — Contact phone for invoicing. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	billing_phone: string;
	/** Billing postal code — Postal code for the invoice. [varchar(255) NOT NULL] */
	billing_postal_code: string;
	/** Billing salutation — Form of address on the invoice. [int unsigned NULL; form-required; references salutation] */
	billing_salutation_id: number | null;
	billing_salutation_id_display_value: string | null;
	/** Billing State — The state or province of the billing address (a `state` id). Empty where the country has none. [int unsigned NULL; references state] */
	billing_state_id: number | null;
	/** Created — When the customer record was first written. [datetime NULL] */
	created: string | null;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_1: string | null;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_2: string | null;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_3: string | null;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_4: string | null;
	/** Customer group — Group deciding which price overrides and payment methods apply to this customer. [int unsigned NULL; form-required; references customer-group] */
	group_id: number | null;
	group_id_display_value: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Temporary record — Whether this customer was created by a guest checkout rather than a registration. Temporary customers are removed by the cleanup task once their carts expire. [int unsigned NOT NULL; logical: boolean] */
	is_temporary: string;
	/** Preferred Language — The language the customer gets e-mails and documents in, as a tag such as en-GB. One of the store's active languages. [varchar(5) NOT NULL] */
	language_tag: string;
	/** Newsletter opt-in — Whether the customer consented to marketing email. [varchar(1) NOT NULL; logical: boolean] */
	newsletter: string;
	/** Host user account — Id of the matching user in the host CMS. Empty for a guest who never registered. [int unsigned NULL] */
	platform_user_id: number | null;
	/** Preferred currency — ID of the currency (GET /currencies) the customer sees prices in once signed in; null for the store's default. The company's preferred currency, where the customer buys for one, counts first. [int unsigned NULL] */
	preferred_currency_id: number | null;
	/** Delivery address line 1 — Street and number for delivery. [varchar(255) NOT NULL] */
	shipping_address_line_1: string;
	/** Delivery address line 2 — Additional delivery address line. [varchar(255) NOT NULL] */
	shipping_address_line_2: string;
	/** Delivery city — City name for delivery, as free text. Where the store uses a managed city list, `shipping_city_id` carries the reference instead. [varchar(255) NOT NULL] */
	shipping_city: string;
	/** Delivery city record — Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `shipping_city`. [int unsigned NULL; references city] */
	shipping_city_id: number | null;
	shipping_city_id_display_value: string | null;
	/** Delivery company — Company name for delivery, when shipping to a business. [varchar(255) NOT NULL] */
	shipping_company_name: string;
	/** Country — The country of the delivery address (a `country` id). [int unsigned NULL; references country] */
	shipping_country_id: number | null;
	/** County — The county of the delivery address (a `county` id). Empty where the state has none. [int unsigned NULL; references county] */
	shipping_county_id: number | null;
	/** Delivery email — Contact email for the delivery. [varchar(255) NOT NULL] */
	shipping_email: string;
	/** Delivery first name — Recipient's first name for delivery. [varchar(255) NOT NULL] */
	shipping_first_name: string;
	/** Delivery last name — Recipient's last name for delivery. [varchar(255) NOT NULL] */
	shipping_last_name: string;
	/** Delivery phone — Contact phone for the delivery. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	shipping_phone: string;
	/** Delivery postal code — Postal code for delivery. [varchar(255) NOT NULL] */
	shipping_postal_code: string;
	/** Delivery salutation — Form of address for the delivery recipient. [int unsigned NULL; references salutation] */
	shipping_salutation_id: number | null;
	shipping_salutation_id_display_value: string | null;
	/** Billing same as delivery — Whether the billing fields mirror the delivery fields. When set, the `billing_*` fields are not maintained separately and should be read from their `shipping_*` counterparts. [varchar(1) NOT NULL; logical: boolean] */
	shipping_same_as_billing: string;
	/** State — The state or province of the delivery address (a `state` id). Empty where the country has none. [int unsigned NULL; references state] */
	shipping_state_id: number | null;
	/** Time zone — IANA time zone name the customer chose (e.g. `America/New_York`). Times shown to the customer, and in e-mails and documents to them, use it. Empty: decided by their billing address, else their browser, else the store default. [varchar(64) NULL; logical: enum] */
	timezone: string | null;
	/** VAT identification number — Customer's VAT identification number, with its country prefix (EL for Greece, XI for Northern Ireland). Checked against the EU's VIES service when the customer saves it; accepted unchecked when VIES cannot be reached. For a store in the EU, a VAT ID of the buyer's own member state - not the store's - makes a delivery to another member state VAT-free (intra-Community supply); a customer in the store's own country pays VAT with or without one. [varchar(255) NOT NULL] */
	vat_number: string;
}

/** One #__cbx_groups record, as Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::getRecord() returns it. */
interface ConfigboxRecordCustomerGroup {
	/** AI agent use — The customer group's level in the decision whether an AI agent may act for a customer: `inherit` - as the store setting for the customer's kind says; `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The customer's company or sales partner (`agent_access`) and the customer (`agent_use`) can say otherwise; the most specific level that is not `inherit` decides. For members of a company the company's customer group is the one read. [varchar(16) NULL; logical: enum] */
	agent_access: string | null;
	/** Tax display mode — In B2B mode, prices in the configuration are displayed net and price overviews are displayed in the form net plus tax is gross. In B2C, no net prices are shown and the included tax is displayed along with the gross price. [varchar(50) NOT NULL; logical: enum] */
	b2b_mode: string;
	/** Custom Field 1. [varchar(255) NOT NULL] */
	custom_1: string;
	/** Custom Field 2. [varchar(255) NOT NULL] */
	custom_2: string;
	/** Custom Field 3. [varchar(255) NOT NULL] */
	custom_3: string;
	/** Custom Field 4. [varchar(255) NOT NULL] */
	custom_4: string;
	/** Discount amount, one-off level 1 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_1 in [amount]] */
	discount_amount_1: number;
	/** Discount amount, one-off level 2 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_2 in [amount]] */
	discount_amount_2: number;
	/** Discount amount, one-off level 3 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_amount_3: number;
	/** Discount amount, one-off level 4 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_amount_4: number;
	/** Discount amount, one-off level 5 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_amount_5: number;
	/** Discount percentage, one-off level 1 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_1 in [percentage]] */
	discount_factor_1: number;
	/** Discount percentage, one-off level 2 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_2 in [percentage]] */
	discount_factor_2: number;
	/** Discount percentage, one-off level 3 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_factor_3: number;
	/** Discount percentage, one-off level 4 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_factor_4: number;
	/** Discount percentage, one-off level 5 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_factor_5: number;
	/** Discount amount, recurring level 1 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_amount_1: number;
	/** Discount amount, recurring level 2 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_amount_2: number;
	/** Discount amount, recurring level 3 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_amount_3: number;
	/** Discount amount, recurring level 4 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_amount_4: number;
	/** Discount amount, recurring level 5 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_amount_5: number;
	/** Discount percentage, recurring level 1 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_factor_1: number;
	/** Discount percentage, recurring level 2 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_factor_2: number;
	/** Discount percentage, recurring level 3 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_factor_3: number;
	/** Discount percentage, recurring level 4 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_factor_4: number;
	/** Discount percentage, recurring level 5 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL] */
	discount_recurring_factor_5: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_recurring_start_1: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_recurring_start_2: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_recurring_start_3: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_recurring_start_4: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_recurring_start_5: number;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_recurring_type_1: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_recurring_type_2: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_recurring_type_3: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_recurring_type_4: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_recurring_type_5: string;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_start_1: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_start_2: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_start_3: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_start_4: number;
	/** For net order totals starting at:. [decimal(20,4) NOT NULL] */
	discount_start_5: number;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_type_1: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_type_2: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_type_3: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_type_4: string;
	/** Discount Type. [varchar(50) NOT NULL; logical: enum] */
	discount_type_5: string;
	/** Enable checkout. [varchar(1) NOT NULL; logical: boolean] */
	enable_checkout_order: string;
	/** Enable Quotation Request. [varchar(1) NOT NULL; logical: boolean] */
	enable_request_quotation: string;
	/** Enable Save Order. [varchar(1) NOT NULL; logical: boolean] */
	enable_save_order: string;
	/** Enable price display in configurator and cart. [varchar(1) NOT NULL; logical: boolean] */
	enable_see_pricing: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Platform Group — The user group of your platform CMS. Choose one to assign new customers to that group. [int unsigned NULL; form-required; references Rovexo\CbxCore\Customer\Models\PlatformGroupsModel; only where a customer group stands for a group of the host (Joomla, Magento)] */
	joomla_user_group_id: number | null;
	/** Company accounts may order without paying first — 1: people ordering for a company account (a direct-customer company) of this customer group place the Commerce order at once, on account - no payment step; the order is unpaid with an invoice to follow. 0: they pay online first where an online payment method is offered (the order exists once the payment went through). Approved sales partners always order on account; private customers of the group never do. An observer of `onConfigboxCommerceOrderOnAccount` can change the answer per order. [varchar(1) NOT NULL; logical: boolean] */
	order_on_account: string;
	/** Sales partners may change prices — The customer group's level in whether a sales partner (whose company is in this group) may set what it charges its customers: `inherit` - the store setting `partner_line_prices`; `allow`; `deny`. A partner company's own `partner_line_prices` can say otherwise; the most specific level that is not `inherit` decides. [varchar(16) NULL; logical: enum] */
	partner_line_prices: string | null;
	/** Automated quotation download. [varchar(1) NOT NULL; logical: boolean] */
	quotation_download: string;
	/** Quote PDF attachment in notification — You need to have a notification for the status Quotation Sent. You can manage notifications at Order Management -> Notifications. [varchar(1) NOT NULL; logical: boolean] */
	quotation_email: string;
	/** Prices in quotes — How the quotes of this customer group get their prices: `inherit` - the store setting `quote_pricing_mode`; `auto` - calculated and shown at once; `on_request` - the customer sees no prices in the shop and in the quote until staff set and release them, and cannot order straight from the cart. Decided in this order: a group that may not see prices (`enable_see_pricing` off) is always on request; then a sales partner company's own `pricing_mode`; then this; then the store setting. [varchar(16) NULL; logical: enum] */
	quote_pricing_mode: string | null;
	/** Name. [varchar(255) NOT NULL; form-required] */
	title: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_1: string | null;
	title_discount_1_de_DE: string;
	title_discount_1_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_2: string | null;
	title_discount_2_de_DE: string;
	title_discount_2_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_3: string | null;
	title_discount_3_de_DE: string;
	title_discount_3_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_4: string | null;
	title_discount_4_de_DE: string;
	title_discount_4_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_5: string | null;
	title_discount_5_de_DE: string;
	title_discount_5_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_recurring_1: string | null;
	title_discount_recurring_1_de_DE: string;
	title_discount_recurring_1_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_recurring_2: string | null;
	title_discount_recurring_2_de_DE: string;
	title_discount_recurring_2_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_recurring_3: string | null;
	title_discount_recurring_3_de_DE: string;
	title_discount_recurring_3_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_recurring_4: string | null;
	title_discount_recurring_4_de_DE: string;
	title_discount_recurring_4_en_GB: string;
	/** Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title_discount_recurring_5: string | null;
	title_discount_recurring_5_de_DE: string;
	title_discount_recurring_5_en_GB: string;
	/** Name in reports — `customer_group` in GA4, at most 36 characters. Empty: the group's title. [varchar(36) NULL] */
	tracking_name: string | null;
}

/** One #__cbx_deal_stage record, as Rovexo\CbxCore\Sales\Models\DealStagesModel::getRecord() returns it. */
interface ConfigboxRecordDealStage {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Position — Where the stage stands in the pipeline - stages are shown from the lowest number to the highest. [int NOT NULL] */
	ordering: number;
	/** Default win probability — Percent, 0 to 100 - what a deal's probability becomes when it moves to this stage. [tinyint unsigned NOT NULL; form-required] */
	probability: number;
	/** Active — Whether sales partners can move deals to this stage. Deals already in a stage that is switched off stay there. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Key — The stage's stable identifier (lowercase letters, digits, underscores) - what an integration maps to its own pipeline, e.g. to a Salesforce StageName. Keep it once deals use the stage. [varchar(64) NOT NULL; form-required] */
	stage_key: string;
	/** Stage name — The stage as sales partners read it, per language. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_eu_vat_rate record, as Rovexo\CbxCore\Pricing\Models\EuVatRatesModel::getRecord() returns it. */
interface ConfigboxRecordEuVatRate {
	/** Rate category — Which of the country's rates: `standard`, `reduced`, `reduced_low` (the lower of two reduced rates), `super_reduced`, `zero` or `parking`. Tax classes name one (their EU rate category). [varchar(50) NOT NULL; form-required; logical: enum] */
	category: string;
	/** Country — The member state, as its ISO 3166 code (GR for Greece). [varchar(50) NOT NULL; form-required; logical: enum] */
	country_code: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Supplied with ConfigBox — Whether updates keep the row up to date (true) or the store changed it (false). Writing a row makes it the store's. [varchar(1) NOT NULL; logical: boolean] */
	is_seed: string;
	/** Note — What the rate applies to (basic foods, a region of its own ...). [varchar(255) NULL] */
	note: string | null;
	/** Rate — The rate in percent. [decimal(20,4) NOT NULL; form-required] */
	rate: number;
	/** Source — Where the rate comes from, with the day it was read. [varchar(255) NOT NULL] */
	source: string | null;
	/** Valid from — The day (Y-m-d) the rate takes effect; the latest row on or before a day is the rate of that day. [date NULL; form-required] */
	valid_from: string | null;
}

/** One #__cbx_examples record, as Rovexo\CbxCore\Catalog\Models\ExamplesModel::getRecord() returns it. */
interface ConfigboxRecordExample {
	/** Description — Explanatory text shown with the example. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Product — The product this example configuration belongs to. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Title — Name of the example, shown to customers as a starting point. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_bom_changes record, as Rovexo\CbxCore\Catalog\Models\BomChangesModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsChange {
	/** Action — `create`, `update` or `delete`. [varchar(10) NOT NULL] */
	action: string;
	/** Changed at — When the change was saved. [datetime NULL] */
	changed_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Product — The product whose materials list changed. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	product_title: string | null;
	/** Record id — The changed record's id. Still recorded after the record is gone. [int NOT NULL] */
	record_id: number;
	/** Record type — `row`, `group`, `reference` or `product` (a change to the list's status or the product's configuration code). [varchar(30) NOT NULL] */
	record_type: string;
	/** Revision — The product's materials-list revision after this change. [int NOT NULL] */
	revision: number;
	/** Summary — One line saying what changed, in the admin's words. [varchar(500) NOT NULL] */
	summary: string;
	/** User id — The platform user who saved the change, or empty for a change made by the system. [int NULL] */
	user_id: number | null;
}

/** One #__cbx_bom_groups record, as Rovexo\CbxCore\Catalog\Models\BomGroupsModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsGroup {
	/** Expectation — What the group promises about its rows for any configuration: empty (nothing), `exactly_one` or `at_least_one`. A configuration that breaks the promise is reported, never silently accepted. [varchar(20) NOT NULL; logical: enum] */
	expect: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Product — The product whose materials list this group belongs to. A group cannot move between products. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	product_title: string | null;
	/** Active — An inactive group and its rows are ignored by the resolver. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Condition — Condition over the configuration deciding whether this group's rows are considered. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. [text NULL; logical: json] */
	rules: string | null;
	/** Title — What this set of parts is, e.g. "Drawer set, four drawers". Carried onto frozen order lines as the group title. [varchar(255) NOT NULL; form-required] */
	title: string;
}

/** One #__cbx_bom_kits record, as Rovexo\CbxCore\Catalog\Models\BomKitsModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsKit {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — What the bundle is. A product transfer matches a kit by this name on the target install. [varchar(200) NOT NULL; form-required] */
	name: string;
	/** Note — A remark for the people maintaining the kit. [varchar(255) NOT NULL] */
	note: string;
	/** Ordering — Sort position in the kits list. [int unsigned NOT NULL] */
	ordering: number;
}

/** One #__cbx_bom_kit_items record, as Rovexo\CbxCore\Catalog\Models\BomKitItemsModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsKitItem {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Kit — The kit this part belongs to. [int unsigned NULL; form-required; references materials-kit] */
	kit_id: number | null;
	kit_id_display_value: string | null;
	kit_name: string | null;
	/** Ordering — Sort position within the kit. [int unsigned NOT NULL] */
	ordering: number;
	/** Part — The part, by its catalogue id. [int unsigned NULL; form-required; references part] */
	part_id: number | null;
	part_id_display_value: string | null;
	part_number: string | null;
	part_status: string | null;
	part_title: string | null;
	part_unit: string | null;
	/** Quantity per kit — How many of the part one kit holds, in the part's unit. Must be positive. [decimal(20,4) NOT NULL; form-required] */
	quantity: number;
}

/** One #__cbx_bom_reference_configs record, as Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsReference {
	/** Expected result — The accepted purchasing list and problems: `{"parts": [{"partNumber", "unit", "quantity"}], "problems": []}`. Empty on create means the first run adopts its own result as the baseline. [text NULL] */
	expected: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Last difference — Read-only. `{"actual": {...}, "added": [], "removed": [], "changed": [], "problems": []}` from the last run. [text NULL] */
	last_diff: string | null;
	/** Last result — Read-only. `pass`, `differs`, `error`, `stale`, or empty before the first run. [varchar(20) NOT NULL; logical: enum] */
	last_result: string;
	/** Last run at — Read-only. When the reference last ran. [datetime NULL] */
	last_run_at: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Product — The product whose materials list this reference checks. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	product_title: string | null;
	/** Selections — The configuration, as an object of question id => selection (an answer id for a question with answers, the entered value otherwise). [text NULL; form-required] */
	selections: string | null;
	/** Title — What this configuration stands for, in the admin's words. [varchar(255) NOT NULL; form-required] */
	title: string;
}

/** One #__cbx_bom_items record, as Rovexo\CbxCore\Catalog\Models\BomItemsModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsRow {
	/** Grid — For kind `choice`: the cells, one per answer (or pair of answers) - `{row_answer_id, column_answer_id, part_id}`. `column_answer_id` is 0 without a second question. A `part_id` of null says the combination needs no part; an answer with no cell is undecided and resolves to a problem line. Sending the field replaces every cell; leaving it out keeps them. [derived, a shape the property declares - see the JSON schema; applies when kind in [choice]] */
	choices: Array<{ row_answer_id: number; column_answer_id: number; part_id: number | null }>;
	/** Second question to choose by — For kind `choice`, optional: a second question - the grid's columns. Empty for a one-dimensional grid. [int unsigned NULL; references question; applies when kind in [choice]] */
	column_question_id: number | null;
	column_question_id_display_value: string | null;
	/** Cut length — Length of one piece in `cut_unit`. `cut_length_calculation_id` wins when set; one of the two is required for a cut row. [decimal(20,4) NULL; applies when measure in [cut]] */
	cut_length: number | null;
	/** Cut length calculation — A calculation giving the length of one piece in `cut_unit`. [int unsigned NULL; references calculation; applies when measure in [cut]] */
	cut_length_calculation_id: number | null;
	cut_length_calculation_id_display_value: string | null;
	/** Pieces — Number of pieces per configured unit, for a cut row. Empty means one; `cut_pieces_calculation_id` wins when set. [decimal(20,4) NULL; applies when measure in [cut]] */
	cut_pieces: number | null;
	/** Pieces calculation — A calculation giving the number of pieces. Empty means the fixed `cut_pieces`. [int unsigned NULL; references calculation; applies when measure in [cut]] */
	cut_pieces_calculation_id: number | null;
	cut_pieces_calculation_id_display_value: string | null;
	/** Cut unit — The unit the cut dimensions are given in: `mm`, `cm`, `m` or `in`. The consumption is converted to the part's own unit (m, m2, ...). [varchar(10) NOT NULL; form-required; logical: enum; applies when measure in [cut]] */
	cut_unit: string;
	/** Cut width — Width of one piece in `cut_unit`, for sheet material. Empty for a length-only cut. [decimal(20,4) NULL; applies when measure in [cut]] */
	cut_width: number | null;
	/** Cut width calculation — A calculation giving the width of one piece in `cut_unit`. [int unsigned NULL; references calculation; applies when measure in [cut]] */
	cut_width_calculation_id: number | null;
	cut_width_calculation_id_display_value: string | null;
	/** Group — The group this row sits in, or empty. The group must belong to the same product. [int unsigned NULL; references materials-group] */
	group_id: number | null;
	group_id_display_value: string | null;
	group_published: string | null;
	group_rules: string | null;
	group_title: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Is the finished item — When true and the row applies, the part IS the configured product as the ERP stocks it; the other lines become informational. [varchar(1) NOT NULL; logical: boolean; applies when kind in [part]] */
	is_finished_item: string;
	/** Kind — How the part is chosen: `part` (a fixed part, `part_id`), `choice` (a grid over the answers of `row_question_id` and optionally `column_question_id`, see `choices`), `pattern` (the part whose number `part_number_pattern` yields from the chosen answers' SKUs), `kit` (every part of `kit_id`, times the kit's quantities), or the key of a custom kind this install ships (a class under bom_row_kinds - `runlength` comes with the component); a custom kind takes its settings through `ksetting_<kind>_<field>` fields. [varchar(20) NOT NULL; form-required; logical: enum] */
	kind: string;
	/** Kind settings — For a custom kind: its settings, written through the `ksetting_<kind>_<field>` fields the kind declares (see the row form) - the blob itself is not written directly. [mediumtext NULL] */
	kind_settings: string | null;
	/** Kit — For kind `kit`: the kit whose parts this row needs. A product transfer matches it by name on the target install. [int unsigned NULL; references materials-kit; applies when kind in [kit]] */
	kit_id: number | null;
	kit_id_display_value: string | null;
	kit_name: string | null;
	/** Measure — `quantity` - a number or a calculation - or `cut` - pieces x length (x width) in `cut_unit`, with the consumption in the part's unit derived from them. [varchar(20) NOT NULL; form-required; logical: enum] */
	measure: string;
	/** Note — A maintainer's note. Never on an order. [varchar(255) NOT NULL] */
	note: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Part — The part this row needs, by its catalogue id. Required for kind `part`, ignored otherwise. [int unsigned NULL; references part; applies when kind in [part]] */
	part_id: number | null;
	part_id_display_value: string | null;
	part_number: string | null;
	part_pack_size: number | null;
	part_status: string | null;
	part_title: string | null;
	part_unit: string | null;
	/** Part number pattern — For kind `pattern`: the part number with placeholders in braces naming the product's questions by internal name - `PRF-{frame}-{width}`. Each is replaced by the chosen answer's SKU (or the typed value for a question without answers); the part with the resulting number is the line's part. [varchar(255) NULL; applies when kind in [pattern]] */
	part_number_pattern: string | null;
	/** Product — The product whose materials list this row belongs to. A row cannot move between products. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	product_title: string | null;
	/** Active — An inactive row is ignored by the resolver. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Quantity — Fixed quantity per configured unit, in the part's unit. Overridden by `quantity_calculation_id` when that is set. [decimal(20,4) NOT NULL; form-required; applies when measure in [quantity]] */
	quantity: number;
	/** Quantity calculation — A calculation of this product whose result is the quantity per configured unit. Empty means the fixed `quantity` is used. [int unsigned NULL; references calculation; applies when measure in [quantity]] */
	quantity_calculation_id: number | null;
	quantity_calculation_id_display_value: string | null;
	/** Rounding — `none`, `whole` (up to a whole unit) or `pack` (up to a multiple of the part's pack size). Applied once, on the line total. [varchar(20) NOT NULL; form-required; logical: enum] */
	rounding: string;
	/** Question to choose by — For kind `choice`: the question whose answers pick the part - the grid's rows. Must be a question of the product with predefined answers. [int unsigned NULL; references question; applies when kind in [choice]] */
	row_question_id: number | null;
	row_question_id_display_value: string | null;
	/** Condition — Condition over the configuration deciding whether this row applies. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. [text NULL; logical: json] */
	rules: string | null;
	/** Scrap percent — Percentage added to the quantity for waste, applied before rounding. 0 for none. [decimal(20,4) NOT NULL] */
	scrap_percent: number;
	/** Valid from — Date from which the row applies, or empty. For a part changeover on a known date. [date NULL] */
	valid_from: string | null;
	/** Valid to — Last date on which the row applies, or empty. [date NULL] */
	valid_to: string | null;
}

/** One #__cbx_bom_item_attributes record, as Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel::getRecord() returns it. */
interface ConfigboxRecordMaterialsRowAttribute {
	/** Materials row — The row this attribute belongs to. [int unsigned NULL; form-required; references materials-row] */
	bom_item_id: number | null;
	bom_item_id_display_value: string | null;
	/** Calculation — The calculation evaluated, for source `calculation`. [int unsigned NULL; references calculation; applies when source in [calculation]] */
	calculation_id: number | null;
	calculation_id_display_value: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — The attribute key as production or the ERP sees it. [varchar(60) NOT NULL; form-required] */
	name: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Question — The question read, for sources `answer_code` and `entry`. [int unsigned NULL; references question; applies when source in [answer_code, entry]] */
	question_id: number | null;
	question_id_display_value: string | null;
	/** Source — `text`, `answer_code`, `entry` or `calculation`. [varchar(20) NOT NULL; form-required; logical: enum] */
	source: string;
	/** Fixed value — The value, for source `text`. [varchar(255) NOT NULL; applies when source in [text]] */
	value: string;
}

/** One #__cbx_notifications record, as Rovexo\CbxCore\Store\Models\NotificationsModel::getRecord() returns it. */
interface ConfigboxRecordNotification {
	/** Customer body — Body of the message sent to the customer. Accepts HTML and placeholders. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_customer in [1]] */
	body: string | null;
	body_de_DE: string;
	body_en_GB: string;
	/** Manager body — Body of the copy sent to the store's managers. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_manager in [1]] */
	bodymanager: string | null;
	bodymanager_de_DE: string;
	bodymanager_en_GB: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — Identifies the notification in the admin. Not sent to anyone. [varchar(255) NOT NULL; form-required] */
	name: string;
	/** Send to customer — Whether the customer receives this notification. [varchar(1) NOT NULL; form-required; logical: boolean] */
	send_customer: string;
	/** Send to managers — Whether the store's managers receive a copy. [varchar(1) NOT NULL; logical: boolean] */
	send_manager: string;
	/** Status Code — The numeric status code of the order, which defines if the order is paid, saved etc. [int NOT NULL; form-required] */
	statuscode: number;
	/** Customer subject — Subject line of the message sent to the customer. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_customer in [1]] */
	subject: string | null;
	subject_de_DE: string;
	subject_en_GB: string;
	/** Manager subject — Subject line of the copy sent to the store's managers. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_manager in [1]] */
	subjectmanager: string | null;
	subjectmanager_de_DE: string;
	subjectmanager_en_GB: string;
}

/** One #__cbx_order_line record, as Rovexo\CbxCore\Sales\Models\OrderLineModel::getRecord() returns it. */
interface ConfigboxRecordOrderLine {
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Import adjustment — Correction applied when the line arrived through an import, reconciling it with the source system's total. Stored as a decimal, in the document's currency. [decimal(20,4) NULL] */
	import_adjustment_net: number | null;
	/** Line total — Unit price times quantity, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	line_total_net: number;
	/** Order — The order this line belongs to. [int unsigned NULL; form-required; references sales-order] */
	order_id: number | null;
	order_id_display_value: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Originating quote line — The quote line this line was cloned from when the quote was converted. [int unsigned NULL] */
	origin_line_item_id: number | null;
	/** Overridden by party — Internal reference, set programmatically rather than through a form. [int unsigned NULL] */
	overridden_by_party_id: number | null;
	/** Override reason — Why the manual price was applied. Free text, for audit. [varchar(255) NULL] */
	override_reason: string | null;
	/** Manual price — Unit price set by hand, replacing the configured one. Empty means the configured price stands. [decimal(20,4) NULL] */
	price_override_net: number | null;
	/** Product — The product this line sells. A reference for reporting only - the line carries its own frozen price and configuration, so changing the product does not alter it. [int unsigned NULL] */
	product_id: number | null;
	/** Quantity — Units ordered on this line. [int unsigned NOT NULL] */
	quantity: number;
	/** Tax amount — Tax charged on this line. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	tax_amount: number;
	/** Tax behaviour — Whether the stored prices are net of tax or inclusive of it. [varchar(50) NOT NULL; logical: enum] */
	tax_behavior: string;
	/** Tax category — Category deciding which rate applies, as used by the tax engine. [varchar(255) NULL] */
	tax_category: string | null;
	/** Tax rate — Rate applied to this line, as a percentage. [decimal(7,4) NOT NULL] */
	tax_rate: number;
	/** Tax status — Whether the line is taxable, exempt or zero-rated. [varchar(50) NOT NULL; logical: enum] */
	tax_status: string;
	/** Taxability reason — Why the line was taxed as it was - the exemption or rule the tax engine applied. [varchar(255) NULL] */
	taxability_reason: string | null;
	/** Taxable amount — Portion of the line the tax rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	taxable_amount: number;
	/** Unit price — Price of one unit before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	unit_price_net: number;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_order_line_config record, as Rovexo\CbxCore\Sales\Models\OrderLineConfigModel::getRecord() returns it. */
interface ConfigboxRecordOrderLineConfig {
	/** Answer — The answer chosen, for answer-based questions. Empty for free input. [int unsigned NULL] */
	answer_id: number | null;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Line — The document line this selection belongs to. [int unsigned NULL; form-required; references order-line] */
	line_id: number | null;
	line_id_display_value: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Displayed value — The selection as it read to the customer at the time, frozen for reprinting the document. [text NULL] */
	output_value: string | null;
	/** Price contribution — What this selection added to the line, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	price_net: number;
	/** Question — The question that was answered. A frozen reference: renaming or deleting the question does not alter this record. [int unsigned NULL] */
	question_id: number | null;
	/** Shown in summaries — Whether this selection appeared in customer-facing summaries, frozen from the question's setting at the time. [varchar(1) NOT NULL; logical: boolean] */
	show_in_overviews: string;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** Stored value — The raw selection as the engine recorded it - an answer id, or the literal input. [text NULL] */
	value: string | null;
	/** Weight contribution — What this selection added to the line's weight. [decimal(20,3) NOT NULL] */
	weight: number;
}

/** One #__cbx_order_tax_rate record, as Rovexo\CbxCore\Sales\Models\OrderTaxRateModel::getRecord() returns it. */
interface ConfigboxRecordOrderTaxRate {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Jurisdiction — Taxing authority the rate belongs to, e.g. a country or state. [varchar(255) NOT NULL] */
	jurisdiction: string;
	/** Line — The line this rate applies to. Empty when it applies to the document as a whole. [int unsigned NULL; references order-line] */
	line_id: number | null;
	line_id_display_value: string | null;
	/** Order — The order (a `sales-order` id) this tax rate belongs to - one row per rate the order charges, frozen when it was placed. [int unsigned NULL; form-required; references sales-order] */
	order_id: number | null;
	order_id_display_value: string | null;
	/** Rate — The rate in percent, e.g. 20.0000 for 20 %. [decimal(7,4) NOT NULL] */
	rate: number;
	/** Tax amount — Amount charged at this rate. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	tax_amount: number;
	/** Tax name — Name of the tax as it appears on the document, e.g. `VAT`. [varchar(255) NOT NULL] */
	tax_name: string;
	/** Taxable amount — Amount the rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	taxable_amount: number;
}

/** One #__cbx_pages record, as Rovexo\CbxCore\Catalog\Models\PagesModel::getRecord() returns it. */
interface ConfigboxRecordPage {
	/** CSS classes — Space-separated classes added to the page's wrapper element in the storefront. Presentation only. [varchar(255) NOT NULL] */
	css_classes: string;
	/** Intro content — Rich text rendered above the page's questions. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** URL segment — The page's slug in configurator URLs. Generated from the title when left empty; must be unique within the product. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	label: string | null;
	label_de_DE: string;
	label_en_GB: string;
	/** Template — If you have custom templates for configurator pages set you can choose one here to display the page in a custom design. [varchar(100) NULL] */
	layoutname: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Product — The product this page belongs to. Pages are the configurator's steps, in `ordering` sequence. [int unsigned NOT NULL; form-required; references product] */
	product_id: number;
	product_id_display_value: string | null;
	joinedby_product_id_to_products_use_recurring_pricing: string | null;
	product_published: string | null;
	product_title: string | null;
	visualization_type: string | null;
	/** Should the page be displayed? — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Title — The page heading, and its label in the configurator's step navigation. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_bom_parts record, as Rovexo\CbxCore\Catalog\Models\PartsModel::getRecord() returns it. */
interface ConfigboxRecordPart {
	/** Created at — When the part was first recorded. [datetime NULL] */
	created_at: string | null;
	/** Description — Longer text about the part, for the people reading a materials list. [text NOT NULL] */
	description: string | null;
	/** External id — The source system's own key for this part. Set by the import; empty for hand-made parts. [varchar(190) NULL] */
	external_id: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Last import run — The id of the import run that last delivered this part (see part-sync-run). Set by the import, empty for a hand-made part. A complete full run marks every part it did not deliver obsolete, using this id. [decimal(20,4) NULL] */
	last_sync_run_id: number | null;
	/** Last synced at — When an import last confirmed this part. Empty for hand-made parts. [datetime NULL] */
	last_synced_at: string | null;
	/** Pack size — Units per pack, for rows that round up to whole packs. Empty when the part is not packed. [decimal(20,4) NULL] */
	pack_size: number | null;
	/** Part number — The ERP's article number. Unique across the catalogue, and what product packages and imports match a part by. A string - leading zeros are kept. [varchar(100) NOT NULL; form-required] */
	part_number: string;
	/** Revision — The part's revision or version as the ERP tracks it, if it does. Frozen onto order lines. [varchar(40) NOT NULL] */
	revision: string;
	/** Part source — The import this part came from, or empty for a part made by hand. [int unsigned NULL; references part-source] */
	source_id: number | null;
	source_id_display_value: string | null;
	/** Status — `active`, `provisional` (created by hand, adopted by the next import that delivers the same part number) or `obsolete` (no longer in its source; kept because rows may point at it). [varchar(20) NOT NULL; form-required; logical: enum] */
	status: string;
	/** Title — The part's description as the ERP has it. A plain string, not translatable. [varchar(255) NOT NULL; form-required] */
	title: string;
	/** Unit of measure — The unit quantities of this part are counted in, as the ERP names it: pc, m, m2, kg, l. Free text. [varchar(20) NOT NULL; form-required] */
	unit: string;
	/** Cost per unit — Purchase cost of one unit in the base currency, for the cost roll-up. Optional; many shops leave it empty. [decimal(20,4) NULL] */
	unit_cost: number | null;
	/** Updated at — When the part was last changed, by hand or by an import. [datetime NULL] */
	updated_at: string | null;
	/** Weight per unit — Weight of one unit in the store's weight unit, for the weight roll-up of a materials list. Empty when unknown. [decimal(20,4) NULL] */
	weight: number | null;
}

/** One #__cbx_part_sources record, as Rovexo\CbxCore\Catalog\Models\PartSourcesModel::getRecord() returns it. */
interface ConfigboxRecordPartSource {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Active — Whether the scheduled sync includes this source. [varchar(1) NOT NULL; logical: boolean] */
	is_active: string;
	/** Last sync at — When the last sync finished, whatever its outcome. [datetime NULL] */
	last_sync_at: string | null;
	/** Last sync message — What the last run reported - the counts, or the error. [varchar(500) NOT NULL] */
	last_sync_message: string;
	/** Last sync status — `ok`, `failed`, or empty before the first run. [varchar(20) NOT NULL] */
	last_sync_status: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Settings — The adapter's settings blob. Write-only: post the adapter's fields as `ssetting_<adapter>_<field>` instead of this. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	settings: string | null;
	/** Adapter key — The adapter that reads this source: `csv`, `rest`, `push` (filled from outside through POST /materials/parts), or a customization-added key. The adapter's own settings are posted as `ssetting_<adapter>_<field>`. [varchar(60) NOT NULL; form-required; logical: enum] */
	source_key: string;
	/** Title — How the source is named in the admin, e.g. "Business Central, live". [varchar(200) NOT NULL; form-required] */
	title: string;
}

/** One #__cbx_part_sync_log record, as Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel::getRecord() returns it. */
interface ConfigboxRecordPartSyncRun {
	/** Adopted — How many parts the run adopted. [int NOT NULL] */
	adopted_count: number;
	/** Created — How many parts the run created. [int NOT NULL] */
	created_count: number;
	/** Finished at — When the run finished, empty while it runs. [datetime NULL] */
	finished_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Message — The counts of a finished run, or the error of a failed one. [text NOT NULL] */
	message: string | null;
	/** Mode — `full` (the whole catalogue, and what was not seen goes obsolete) or `incremental` (what changed since the last successful run). [varchar(20) NOT NULL; logical: enum] */
	mode: string;
	/** Obsoleted — How many parts the run obsoleted. [int NOT NULL] */
	obsoleted_count: number;
	/** Seen — How many parts the run seen. [int NOT NULL] */
	seen_count: number;
	/** Part source — The source this run imported from. [int unsigned NULL; form-required; references part-source] */
	source_id: number | null;
	source_id_display_value: string | null;
	/** Started at — When the run started. [datetime NULL] */
	started_at: string | null;
	/** Status — `running`, `ok` or `failed`. [varchar(20) NOT NULL; logical: enum] */
	status: string;
	/** Updated — How many parts the run updated. [int NOT NULL] */
	updated_count: number;
}

/** One #__cbx_party record, as Rovexo\CbxCore\Customer\Models\PartyModel::getRecord() returns it. */
interface ConfigboxRecordParty {
	/** Company name — The company a person buys for, given with buyer type `company`. Copied onto the billing address of new orders and quotes. Not the name of a company account (see companies). [varchar(255) NULL; applies when kind in [person]] */
	buyer_company_name: string | null;
	/** Buyer reference — EN 16931 BT-10: the reference the customer wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own; empty here falls back to the customer's company. [varchar(255) NULL] */
	buyer_reference: string | null;
	/** Buys as — What the customer said at checkout, in the quote request or in the customer area ("I'm buying as"): `private` (a consumer: prices with VAT, consumer rights such as withdrawal) or `company` (a business). Null: not chosen yet - asked at the next checkout. Company accounts, sales partners and PunchOut buyers are always treated as `company`, whatever this says. Changing it never changes orders or quotes already made; they keep their own `buyerType`. [varchar(16) NULL; logical: enum; applies when kind in [person]] */
	buyer_type: string | null;
	/** Buyer type set at — When `buyerType` was set last, UTC. Written by the store, never send it. [datetime NULL] */
	buyer_type_changed_at: string | null;
	/** Buyer type set by — Where `buyerType` was set last: `checkout`, `quote_request`, `account` (customer area), `staff` (back office), `store` (a store's own code). Written by the store, never send it. [varchar(24) NULL] */
	buyer_type_source: string | null;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Default billing address — Address pre-selected for invoicing. Documents keep their own address references, so changing this does not alter an order that already exists. [int unsigned NULL; references address] */
	default_billing_address_id: number | null;
	/** Default delivery address — Address pre-selected for delivery. Documents keep their own address references. [int unsigned NULL; references address] */
	default_shipping_address_id: number | null;
	/** Display name — The name used wherever the party is shown as one string. For an organization this is the company name; for a person it is normally derived from the first and last name. [varchar(255) NOT NULL; form-required] */
	display_name: string;
	/** Email — Primary contact address for the party. [varchar(255) NULL] */
	email: string | null;
	/** First name — Given name. Meaningful when `kind` is a person. [varchar(255) NULL; applies when kind in [person]] */
	first_name: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Details withheld — Allows the sales partner to withhold this customer's details. [varchar(1) NOT NULL; logical: boolean] */
	is_anonymous: string;
	/** Party type — Whether this party is a person or an organization. Decides which name fields carry meaning: a person uses `first_name`/`last_name`, an organization uses `display_name`. [varchar(16) NOT NULL; logical: enum] */
	kind: string;
	/** Last name — Family name. Meaningful when `kind` is a person. [varchar(255) NULL; applies when kind in [person]] */
	last_name: string | null;
	/** Customer of — The sales partner who keeps this customer. Empty for your own, direct customers. [int unsigned NULL; references party] */
	owner_agent_party_id: number | null;
	/** Phone — Primary contact number for the party. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL] */
	phone: string | null;
	/** Host user account — Id of the matching user in the host system (the Joomla or WordPress user). Empty for a party that has no login. [int unsigned NULL] */
	platform_user_id: number | null;
	/** Preferred currency — ID of the currency (GET /currencies) new quotes for this party are made in; null leaves it to the company or the store. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`. [int unsigned NULL] */
	preferred_currency_id: number | null;
	/** Tax ID — Tax registration number used as a hint; the address is authoritative for tax. [varchar(255) NULL] */
	tax_id: string | null;
	/** Tax ID type — Which scheme `tax_id` belongs to, e.g. an EU VAT number or an ABN. Determines how it is interpreted, not whether it is valid. [varchar(50) NULL; logical: enum] */
	tax_id_type: string | null;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_party_relationship record, as Rovexo\CbxCore\Customer\Models\PartyRelationshipModel::getRecord() returns it. */
interface ConfigboxRecordPartyRelationship {
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Person — The person (contact). [int unsigned NULL; form-required; references party] */
	from_party_id: number | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Primary contact — Whether this person is the main contact for the organization. At most one relationship per organization should carry it. [varchar(1) NOT NULL; logical: boolean] */
	is_primary: string;
	/** Relationship type — How the person relates to the organization, e.g. employee or authorised buyer. [varchar(50) NOT NULL; logical: enum] */
	relation: string;
	/** Organization — The organization the person is related to. [int unsigned NULL; form-required; references party] */
	to_party_id: number | null;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** Valid from — Date the relationship takes effect. Empty means it is already in effect. [datetime NULL] */
	valid_from: string | null;
	/** Valid until — Date the relationship lapses. Empty means it does not lapse. [datetime NULL] */
	valid_to: string | null;
}

/** One #__cbx_payment record, as Rovexo\CbxCore\Payment\Models\CommercePaymentModel::getRecord() returns it. */
interface ConfigboxRecordPayment {
	/** Amount — The amount of this payment, as a decimal in `currency`. [decimal(20,4) NOT NULL] */
	amount: number;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Currency — ISO 4217 code the amount is expressed in. [char(3) NOT NULL] */
	currency: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Order — The order this payment settles. [int unsigned NOT NULL; form-required] */
	order_id: number;
	/** Payment provider — The provider this payment was taken through. [int unsigned NULL] */
	provider_id: number | null;
	/** Provider key — Identifier of the payment connector that handled this payment, as registered in the store. [varchar(64) NOT NULL] */
	provider_key: string;
	/** Status — Where the payment stands - authorised, captured, refunded or failed. [varchar(16) NOT NULL; logical: enum] */
	status: string;
	/** Provider transaction — The provider's own reference for this payment. What you quote when reconciling with them. [varchar(191) NULL] */
	transaction_id: string | null;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_payment_methods record, as Rovexo\CbxCore\Payment\Models\PaymentMethodsModel::getRecord() returns it. */
interface ConfigboxRecordPaymentMethod {
	/** Legacy connector — Choose from one of the installed payment classes. After saving you will see additional specific settings at the bottom of the form. [varchar(100) NULL; applies when provider in []] */
	connector_name: string | null;
	/** Available for these countries — Select the countries in which this payment method shall be available for. The system compares this with the billing address country of the customer. The customer group filter applies in addition to this filter. [derived array of assigned ids, from the xref table; references country] */
	country_ids: number[];
	/** Available for these customer groups — Select for which customer groups this payment method shall be available for. Mind that the country list below filters on top of this. [derived array of assigned ids, from the xref table; references customer-group] */
	customer_group_ids: number[];
	/** Description — Explanatory text shown with the option at checkout. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	desc: string | null;
	desc_de_DE: string;
	desc_en_GB: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Payment service provider settings — The settings of a payment method that runs on a legacy payment connector (merchant ids, keys and the like). Methods on a payment provider keep theirs on the provider. [text NULL; applies when provider in []; sensitive - on this server-side record, but stripped from every API read] */
	params: string | null;
	/** Percentage surcharge — Fee as a percentage of the order total, added to the flat fee. [decimal(20,4) NOT NULL] */
	percentage: number;
	/** Fixed surcharge — Flat fee added when this option is chosen, before tax. [decimal(20,4) NOT NULL] */
	price: number;
	/** Maximum order total — Largest order total this option is offered for. [decimal(20,4) NOT NULL] */
	price_max: number;
	/** Minimum order total — Smallest order total this option is offered for. [decimal(20,4) NOT NULL] */
	price_min: number;
	/** Payment provider — Registry key of the new-style payment provider this method is bound to (the discovered providers, e.g. stripe or demopay), or empty for legacy connector methods. A method must not carry both a provider and a connector_name. [varchar(50) NOT NULL; logical: enum] */
	provider: string;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Tax class — Tax class applied to the payment surcharge, if any. [int unsigned NULL; references tax-class] */
	taxclass_id: number | null;
	taxclass_id_display_value: string | null;
	/** Name — The payment option as customers read it at checkout. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_payment_provider record, as Rovexo\CbxCore\Payment\Models\PaymentProviderModel::getRecord() returns it. */
interface ConfigboxRecordPaymentProvider {
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Provider key — Identifier of the connector implementation this record configures. Must match a connector the store ships. [varchar(64) NOT NULL; form-required; logical: enum] */
	provider_key: string;
	/** Published — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [tinyint(1) NOT NULL; logical: boolean] */
	published: string;
	/** Settings — The provider's credentials and options (API keys, webhook secret, test mode), as the provider's form sets them. [longtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	settings: string | null;
	/** Test mode — Whether the provider runs against its sandbox. Payments taken in test mode are not real. [varchar(1) NOT NULL; logical: boolean] */
	test_mode: string;
	/** Name — The name of the payment method as customers read it at checkout, one per language (`title_en_GB`, `title_de_DE`, …). A language without one shows the name of the store's main language; left empty there as well, the connector's own name is taken when the record is saved. Changing it changes the checkout from then on; an order keeps the payment method by its `provider_key`. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string | null;
	title_de_DE: string;
	title_en_GB: string;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_products record, as Rovexo\CbxCore\Catalog\Models\ProductsModel::getRecord() returns it. */
interface ConfigboxRecordProduct {
	/** AI assistant advice — Free-text guidance for an AI assistant configuring this product, surfaced in the storefront MCP tools as `aiAdvice`. For what is specific to THIS product and not derivable from its questions and rules - a sensible order to ask in, which answers usually decide the rest, a constraint the rules cannot express, vocabulary a customer is likely to use. Empty for most products; the generic advice about how a configurator behaves is already given to assistants. [text NOT NULL] */
	ai_agent_advice: string | null;
	/** Base price — Starting price of the configuration before any answer or calculation adds to it, in the store's base currency and net of tax. [decimal(20,4) unsigned NOT NULL; only where CBX shows the products (not in Magento)] */
	baseprice: number;
	/** Base price overrides — Per customer-group base prices, as a JSON array. Empty is `[]`, never an empty string - a blank here is what once produced a 500 on the product list. [text NOT NULL; logical: json; only where CBX shows the products (not in Magento)] */
	baseprice_overrides: string;
	/** Recurring base price — Starting recurring (subscription) price. Only used when `use_recurring_pricing` is set. [decimal(20,4) unsigned NOT NULL; only where CBX shows the products (not in Magento)] */
	baseprice_recurring: number;
	/** Recurring base price overrides — Per customer-group recurring base prices, as a JSON array. Empty is `[]`, never an empty string. [text NOT NULL; logical: json; only where CBX shows the products (not in Magento)] */
	baseprice_recurring_overrides: string;
	/** Base weight — Weight of the configuration before any answer adds to it, in the store's weight unit. [decimal(20,4) unsigned NOT NULL; only where CBX shows the products (not in Magento); default elsewhere 0] */
	baseweight: number;
	/** Materials list revision — Read-only. Incremented by every change to the product's rows, groups or references; frozen onto order lines. [int NOT NULL] */
	bom_revision: number;
	/** Materials list status — `draft` (the list is being built and is not frozen onto orders) or `active` (every order line of this product gets its resolved materials). [varchar(20) NOT NULL; logical: enum] */
	bom_status: string;
	/** Brand — Brand or manufacturer name. [varchar(255) NULL] */
	brand: string | null;
	/** Configuration code generator — What makes the product's configuration code: `none`, `pattern` (from `configuration_code_pattern`), `automatic` (the product's SKU and the chosen answers' SKUs, joined by `csetting_automatic_separator`) or the key of a generator this store added in its customization folder. Its settings are written as fields `csetting_<generator>_<setting>`. Giving a product without a generator its first pattern sets `pattern`. [varchar(64) NOT NULL] */
	configuration_code_generator: string;
	/** Configuration code pattern — For the generator `pattern`: a text with placeholders in braces naming the product's questions by internal name - `WB-{frame}-{width}` - filled from the chosen answers' SKUs (or the typed value) into a readable configuration code. [varchar(255) NOT NULL; applies when configuration_code_generator in [pattern]] */
	configuration_code_pattern: string;
	/** Configuration code settings — The settings of the chosen generator. Write-only: post them as `csetting_<generator>_<setting>` instead of this. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	configuration_code_settings: string | null;
	/** Custom Price Text — A custom text to display instead of the base price, e.g. 100-600 Euro. Use %s as placeholder for the price or use [100] to change 100 in the current currency. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	custom_price_text: string | null;
	custom_price_text_de_DE: string;
	custom_price_text_en_GB: string;
	/** Custom Price Text Recurring Price — A custom text to display instead of the base price, e.g. 100-600 Euro. Use %s as placeholder for the price or use [100] to change 100 in the current currency. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	custom_price_text_recurring: string | null;
	custom_price_text_recurring_de_DE: string;
	custom_price_text_recurring_en_GB: string;
	/** Made in — ID of the country the product is made in. Goes on the customs papers. [int unsigned NULL; references country] */
	customs_origin_country: number | null;
	/** Customs tariff number — The HS or tariff number of the product, digits only. Goes on the customs papers of parcels that leave the customs area. [varchar(20) NOT NULL] */
	customs_tariff_number: string;
	/** Description — Rich text shown on the product's own page. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** Dispatch time — Delivery lead time shown to customers, as free text. Display only; it does not affect any calculation. [int unsigned NULL; only where CBX shows the products (not in Magento)] */
	dispatch_time: number | null;
	/** ECLASS code — Classification code in the ECLASS standard, e.g. 21-01-04-90. [varchar(255) NULL] */
	eclass_code: string | null;
	/** Reviews — Whether customer reviews are shown and accepted for this product. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	enable_reviews: string;
	/** External reviews id — Identifier used by a third-party review provider to match this product. [varchar(255) NOT NULL; only where CBX shows the products (not in Magento); applies when enable_reviews in [1, 2]] */
	external_reviews_id: string;
	/** Gallery picture shape — The aspect ratio of the product page slideshow's picture boxes and small pictures: `4-3` (the default), `3-2`, `16-9` or `1-1`. A picture of another shape is trimmed to fill the box; the large view in the dialog shows it whole. Presentation only. [varchar(8) NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	gallery_ratio: string;
	/** GTIN — Global Trade Item Number (EAN/UPC), 8 to 14 digits. Published in the catalogue and in the product page's structured data. [varchar(255) NULL] */
	gtin: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** URL segment — The product's slug in storefront URLs. Generated from the title when left empty; must be unique. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	label: string | null;
	label_de_DE: string;
	label_en_GB: string;
	/** Layout — Template override used to render this product's configurator. Empty uses the store default. [varchar(100) NULL; only where CBX shows the products (not in Magento); applies when product_details_page_type in [configbox_page]] */
	layoutname: string | null;
	/** Long description — Secondary rich text for a product detail pane. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento); applies when product_details_page_type in [configbox_page]] */
	longdescription: string | null;
	longdescription_de_DE: string;
	longdescription_en_GB: string;
	/** Made to specification — Whether the product is made to the customer's specification or clearly personalised, so the consumer's right of withdrawal does not apply (Art. 16(c) Directive 2011/83/EU): 1 = yes, 0 = no, 2 = follow the store setting `made_to_spec_default`. The checkout shows a notice for such products and the withdrawal button leaves them out. [tinyint unsigned NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	made_to_spec: string;
	/** Manufacturer part number — The manufacturer's own part number, where it differs from the SKU. [varchar(255) NULL] */
	mpn: string | null;
	/** Order unit — Unit of measure as a UN/ECE Recommendation 20 code (C62 = piece). Empty means piece. [varchar(255) NULL] */
	order_unit: string | null;
	/** Configurator page layout — Where the product picture (`visualization`), the selections overview (`overview`) and the questions (`configurator`) go on the configurator page, per screen size: a preset by name, or `custom` with `desktop`, `tablet` and `phone`. `{"preset":"default"}` uses the store's default (settings `page_layout`). Normalised on write: the questions are always visible, each block appears once, a left column width outside 3-9 becomes 7. A block hidden at every size is not rendered. Not used on Magento. [text NULL; only where CBX shows the products (not in Magento)] */
	page_layout: { preset: "default" | "standard" | "configurator-left" | "picture-top" | "one-column" | "no-picture" | "custom"; desktop?: { left?: number; blocks?: Array<{ block: "visualization" | "overview" | "configurator"; place: "top" | "left" | "right"; visible: boolean }> }; tablet?: { left?: number; blocks?: Array<{ block: "visualization" | "overview" | "configurator"; place: "top" | "left" | "right"; visible: boolean }> }; phone?: { blocks?: Array<{ block: "visualization" | "overview" | "configurator"; visible: boolean }> } };
	/** Block Navigation if selections are missing. — Choose yes to force the customer to make all required selections before moving to the next page. Adding to the cart is always blocked until all selections are made. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento); default elsewhere 0] */
	page_nav_block_on_missing_selections: string;
	/** Show cart button only on last page — When you choose yes, the add-to-cart button shows only on the last page. Otherwise it will show on all pages. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento); default elsewhere 0; applies when page_nav_show_buttons in [1, 2]] */
	page_nav_cart_button_last_page_only: string;
	/** Show page navigation with next and previous buttons — Choose yes to show next and previous buttons below the page questions. [varchar(50) NOT NULL; logical: enum] */
	page_nav_show_buttons: string;
	/** Show page navigation using tabs — Choose yes to show page tabs above the page questions. [varchar(50) NOT NULL; logical: enum] */
	page_nav_show_tabs: string;
	/** Packaging on each side — Thickness of the packaging on every side of a parcel, in the store's length unit. Added twice to each side. [decimal(20,4) NOT NULL] */
	parcel_padding: number;
	/** Pieces per parcel — How many pieces go into one parcel. The ordered quantity is split by it; pieces are stacked on their shortest side. [int unsigned NOT NULL] */
	parcel_pieces: number;
	/** Weight of the packaging — What the packaging of one parcel weighs, in the store's weight unit. [decimal(20,4) NOT NULL] */
	parcel_weight: number;
	/** Sales partner commission — Commission a sales partner earns on this product, as a percentage of its net value. Empty = the partner's or the store's percentage applies. A sales-partner-product row wins over this. [decimal(5,2) NULL] */
	partner_commission_percent: number | null;
	/** Sales partner overage share — The share of the overage (what a partner sells for above the store's price) a sales partner keeps on this product, as a percentage. Empty = the partner's or the store's percentage applies. [decimal(5,2) NULL] */
	partner_overage_percent: number | null;
	/** Expand Configurator Pages — Whether the page groups in the overview of the recurring prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_expand_categories: string;
	/** Show Configurator Pages — Whether the overview of the recurring prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_categories: string;
	/** Show overview — Whether the configurator page shows the price overview of the recurring prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_overview: string;
	/** Show Prices — Whether customers see the recurring prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_prices: string;
	/** Show question prices — Whether customers see what each question and answer adds to the recurring price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_questionprices: string;
	/** Show questions — Whether the overview of the recurring prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_questions: string;
	/** Show taxes — Whether the overview of the recurring prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_show_taxes: string;
	/** Expand Configurator Pages — Whether the page groups in the overview of the one-off (regular) prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_expand_categories: string;
	/** Show Configurator Pages — Whether the overview of the one-off (regular) prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_categories: string;
	/** Show overview — Whether the configurator page shows the price overview of the one-off (regular) prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_overview: string;
	/** Show Prices — Whether customers see the one-off (regular) prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure and the cart has no total; the product can then be quoted, not ordered. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_prices: string;
	/** Show question prices — Whether customers see what each question and answer adds to the one-off (regular) price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_questionprices: string;
	/** Show questions — Whether the overview of the one-off (regular) prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_questions: string;
	/** Show taxes — Whether the overview of the one-off (regular) prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_show_taxes: string;
	/** Show delivery option — Whether the price overview on the configurator page shows the delivery (shipping) line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_show_delivery_options: string;
	/** Show net in B2C mode — Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_show_net_in_b2c: string;
	/** Show payment option — Whether the price overview shows the payment line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum] */
	pm_show_payment_options: string;
	/** Overview shown first — Which of the two selection overviews (one-off and recurring prices) comes first on configurator pages: 1 one-off, 0 recurring, 2 the shop-wide setting. Only relevant when `use_recurring_pricing` is set. [varchar(50) NOT NULL; logical: enum; applies when use_recurring_pricing in [1]] */
	pm_show_regular_first: string;
	/** Price Label — Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento); applies when use_recurring_pricing in [1]] */
	pricelabel: string | null;
	pricelabel_de_DE: string;
	pricelabel_en_GB: string;
	/** Price Label Recurring — Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	pricelabel_recurring: string | null;
	pricelabel_recurring_de_DE: string;
	pricelabel_recurring_en_GB: string;
	/** Product image — Image shown in product lists and on the product page. Unrelated to the configurator visualisation - that uses `visualization_base_image`. [varchar(255) NOT NULL; only where CBX shows the products (not in Magento)] */
	prod_image: string;
	prod_image_href: string;
	prod_image_path: string;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `product_custom_1`. [text NOT NULL] */
	product_custom_1: string;
	/** Custom field 2 — Free-text slot for integrations. Readable as `product_custom_2`. [text NOT NULL] */
	product_custom_2: string;
	/** Custom field 3 — Free-text slot for integrations. Readable as `product_custom_3`. [text NOT NULL] */
	product_custom_3: string;
	/** Custom field 4 — Free-text slot for integrations. Readable as `product_custom_4`. [text NOT NULL] */
	product_custom_4: string;
	/** Custom Field 5 — You can access this field with the key product_custom_5. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	product_custom_5: string | null;
	product_custom_5_de_DE: string;
	product_custom_5_en_GB: string;
	/** Custom Field 6 — You can access this field with the key product_custom_6. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	product_custom_6: string | null;
	product_custom_6_de_DE: string;
	product_custom_6_en_GB: string;
	/** Show product detail panes in configurator pages — See the section product detail panes below. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	product_detail_panes_in_configurator_steps: string;
	/** Show product detail panes in product pages — See the section product detail panes below. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento); applies when product_details_page_type in [configbox_page]] */
	product_detail_panes_in_product_pages: string;
	/** Product panes display method — Choose the way the product detail panes should be displayed. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	product_detail_panes_method: string;
	/** Details page — Which kind of product detail page is rendered before the configurator, if any. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	product_details_page_type: string;
	/** Details URL — External URL used when the details page type points elsewhere. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento); applies when product_details_page_type in [cms_page]] */
	product_details_url: string | null;
	product_details_url_de_DE: string;
	product_details_url_en_GB: string;
	/** In which product lists do you want to show this product? — Manage product lists in the menu to the left. [derived array of assigned ids, from the xref table; references product-list; only where CBX shows the products (not in Magento)] */
	product_list_ids: number[];
	/** Published — Whether the product is live. An unpublished product stays readable through the API but cannot be configured or bought. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	published: string;
	/** Recurring Interval — The interval recurring prices are due. E.g. 'monthly'. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	recurring_interval: string | null;
	recurring_interval_de_DE: string;
	recurring_interval_en_GB: string;
	/** Offer to buy it as shown — For a configurable product with `show_buy_button` on: whether the product list and the product page offer Buy beside Configure when the preset answers already make a complete configuration. Off, the customer always goes through the configurator. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	show_buy_as_shown: string;
	/** Show buy button — Whether the product list and the product page offer Buy. Off, neither does; for a configurable product `show_buy_as_shown` decides as well. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	show_buy_button: string;
	/** Show a product details button on product list page? — Be sure to make appropriate settings at Display on Product detail pages. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	show_product_details_button: string;
	/** Height — The height of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then. [decimal(20,4) NOT NULL] */
	size_height: number;
	/** Length — The length of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then. [decimal(20,4) NOT NULL] */
	size_length: number;
	/** Width — The width of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then. [decimal(20,4) NOT NULL] */
	size_width: number;
	/** SKU — Stock keeping unit for the product. Carried onto order lines, so it is what an ERP or fulfilment integration matches on. [varchar(255) NOT NULL; only where CBX shows the products (not in Magento); default elsewhere 0] */
	sku: string;
	/** Tax class — Tax class applied to the one-off total. [int unsigned NULL; references tax-class; only where CBX shows the products (not in Magento)] */
	taxclass_id: number | null;
	taxclass_id_display_value: string | null;
	/** Recurring tax class — Tax class applied to the recurring total, which may differ from the one-off rate. [int unsigned NULL; references tax-class; only where CBX shows the products (not in Magento)] */
	taxclass_recurring_id: number | null;
	taxclass_recurring_id_display_value: string | null;
	/** Title — The product name as customers read it, in listings, the configurator and summaries. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
	/** Tracking category — Levels separated by ` > `, five at most: `item_category` to `item_category5`, `product_type` in Google feeds. [varchar(500) NULL] */
	tracking_category: string | null;
	/** Google product category — Numeric ID of the Google product taxonomy. [varchar(16) NULL] */
	tracking_google_category: string | null;
	/** Item group ID — `item_group_id` in the Google and Meta catalogues. [varchar(50) NULL] */
	tracking_group_id: string | null;
	/** Tracking ID — `item_id` in GA4, `id` in the Google and Meta catalogues, `product_id` at Pinterest. 1-50 characters `A-Z a-z 0-9 - _`, unique. Generated from the title when empty. [varchar(50) NULL] */
	tracking_item_id: string | null;
	/** Tracking name — `item_name` in GA4. Taken from the title once, then independent of it. [varchar(100) NULL] */
	tracking_item_name: string | null;
	/** LinkedIn conversion ID — ID of a LinkedIn conversion rule for this product. [varchar(32) NULL] */
	tracking_linkedin_id: string | null;
	/** UNSPSC code — Classification code in the UNSPSC standard, eight digits. [varchar(255) NULL] */
	unspsc_code: string | null;
	/** Recurring pricing — Whether this product carries a second, recurring total alongside the one-off one. Off makes every `*_recurring` field inert. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	use_recurring_pricing: string;
	/** Base image — Bottom layer of a `composite` visualisation, over which the selected answers' images are stacked. Ignored for the other visualisation types. The record also carries read-only `visualization_base_image_href` and `visualization_base_image_path`. [varchar(255) NOT NULL; applies when visualization_type in [composite]] */
	visualization_base_image: string;
	visualization_base_image_href: string;
	visualization_base_image_path: string;
	/** Visualization renderer — For the visualization type `generated`: what makes the image of the selections. `store` takes the renderer of the settings; `endpoint` posts the selections to a web address and shows what comes back; any other value is the key of a renderer this store added in its customization folder. A renderer's settings are written as fields `vsetting_<renderer>_<setting>`, for `endpoint`: `vsetting_endpoint_url`, `vsetting_endpoint_secret`, `vsetting_endpoint_authorization` and `vsetting_endpoint_timeout`. [varchar(64) NOT NULL; applies when visualization_type in [generated]] */
	visualization_renderer: string;
	/** Visualization settings — The settings of the chosen renderer. Write-only: post them as `vsetting_<renderer>_<setting>` instead of this. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	visualization_settings: string | null;
	/** Visualisation — Which viewer the configurator renders beside the questions. `none` shows no visualisation; `composite` stacks the selected answers' images over `visualization_base_image`, ordered by each answer's `visualization_stacking`; `generated` shows the image or 3D model that `visualization_renderer` makes of the selections. [varchar(50) NOT NULL; logical: enum] */
	visualization_type: string;
	/** Reference price — Struck-through price shown beside the total to indicate a reduction. Display only; never enters a total. [decimal(20,4) NOT NULL; only where CBX shows the products (not in Magento)] */
	was_price: number;
	/** Recurring reference price — Struck-through recurring price. Display only; never enters a total. [decimal(20,4) NOT NULL; only where CBX shows the products (not in Magento)] */
	was_price_recurring: number;
}

/** One #__cbx_product_detail_panes record, as Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::getRecord() returns it. */
interface ConfigboxRecordProductDetailPane {
	/** Content — Rich text shown in the pane. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	content: string | null;
	content_de_DE: string;
	content_en_GB: string;
	/** CSS classes — Space-separated classes added to the pane's wrapper element. Presentation only. [varchar(255) NOT NULL] */
	css_classes: string;
	/** Heading — The pane's title, shown as its tab or accordion label. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	heading: string;
	heading_de_DE: string;
	heading_en_GB: string;
	/** Heading Icon — The symbol is decorative and will be displayed next to the heading. [varchar(255) NOT NULL] */
	heading_icon_filename: string;
	heading_icon_filename_href: string;
	heading_icon_filename_path: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Product — The product whose detail page this pane appears on. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	product_published: string | null;
	product_title: string | null;
}

/** One #__cbx_product_group_rate record, as Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel::getRecord() returns it. */
interface ConfigboxRecordProductGroupRate {
	/** Commission — The commission sales partners of this customer group earn on this product, as a percentage. Empty = no override. [decimal(5,2) NULL] */
	commission_percent: number | null;
	/** Created at — When the record was created (UTC). [datetime NULL] */
	created_at: string | null;
	/** Customer group — The customer group these percentages are for - the group of the sales partner's company, not of the customer it sells to. One row per product and group. [int unsigned NULL; form-required; references customer-group] */
	group_id: number | null;
	group_id_display_value: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Overage share — The share of the overage sales partners of this customer group keep on this product, as a percentage. Empty = no override. [decimal(5,2) NULL] */
	overage_percent: number | null;
	/** Product — The product these percentages are for. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Updated at — When the record was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_lists record, as Rovexo\CbxCore\Catalog\Models\ListsModel::getRecord() returns it. */
interface ConfigboxRecordProductList {
	/** Description — Rich text rendered above the products. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** Featured product — The product shown large above the cards of the unfiltered list. Null for none. Shown only while the product is published and assigned to this list. [int unsigned NULL; references product] */
	featured_product_id: number | null;
	featured_product_id_display_value: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** URL segment — The list's slug in its storefront address. Generated from the title when left empty. A word that is taken (by another list, a product or a page of the shop) gets a number behind it; the returned record has the final one. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)] */
	label: string | null;
	label_de_DE: string;
	label_en_GB: string;
	/** Template — If you created special templates for product overviews you can choose it here. [varchar(100) NULL] */
	layoutname: string | null;
	/** Ordering — The list's place among the product lists. The category chips of a product list follow it where the store setting `product_list_chip_order` is `ordering`. [int NOT NULL] */
	ordering: number;
	/** Product order — How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field. [varchar(50) NOT NULL; logical: enum] */
	product_sorting: string;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Title — The product list's name, shown as the heading of its storefront page. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
	/** Tracking category — Category path for products without one of their own. [varchar(500) NULL] */
	tracking_category: string | null;
	/** Tracking ID — `item_list_id` in GA4. Generated from the title when empty. [varchar(50) NULL] */
	tracking_list_id: string | null;
	/** Tracking name — `item_list_name` in GA4. [varchar(100) NULL] */
	tracking_list_name: string | null;
}

/** One #__cbx_xref_list_product record, as Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel::getRecord() returns it. */
interface ConfigboxRecordProductListAssignment {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Product list — The list the product appears on. [int unsigned NOT NULL; form-required; references product-list] */
	list_id: number;
	list_id_display_value: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Product — The product being placed on the list. [int unsigned NOT NULL; form-required; references product] */
	product_id: number;
	product_id_display_value: string | null;
}

/** One #__cbx_product_media record, as Rovexo\CbxCore\Catalog\Models\ProductMediaModel::getRecord() returns it. */
interface ConfigboxRecordProductMedia {
	/** Alternative text — What the item shows, for screen readers, search engines and agents. Falls back to the title, then the product title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	alt: string | null;
	alt_de_DE: string;
	alt_en_GB: string;
	/** Embed address — An https address shown in a sandboxed frame (for example https://player.vimeo.com/video/76979871). Loaded only when the visitor presses play. [varchar(255) NOT NULL; applies when media_type in [embed]] */
	embed_url: string;
	/** File — File name of the uploaded picture or video in the public data store (product_media/). Upload it through the admin form; `file_href` is its URL. [varchar(255) NOT NULL; applies when media_type in [image, video]] */
	file: string;
	file_href: string;
	file_path: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Kind — `image` (an uploaded picture), `video` (an uploaded video file), `youtube` (a YouTube video by id) or `embed` (an https page shown in a frame, e.g. a Vimeo player). Decides which of file, youtube_id and embed_url apply. [varchar(50) NOT NULL; form-required; logical: enum] */
	media_type: string;
	/** Position — Position in the slideshow, ascending. The product image is always shown first. [int NOT NULL] */
	ordering: number;
	/** Still picture — File name of the still shown before a video or embed plays (product_media_posters/). For YouTube items it is fetched from YouTube on save when none was uploaded. [varchar(255) NOT NULL; applies when media_type in [embed, video, youtube]] */
	poster: string;
	poster_href: string;
	poster_path: string;
	/** Product — The product whose slideshow this item belongs to. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Published — Whether the item is shown in the storefront slideshow and handed to agents. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Title — Caption shown below the slide. Optional. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string | null;
	title_de_DE: string;
	title_en_GB: string;
	/** YouTube video id — The 11-character YouTube video id. Any YouTube address sent here (watch, share, shorts, embed) is reduced to the id on save. [varchar(255) NOT NULL; applies when media_type in [youtube]] */
	youtube_id: string;
}

/** One #__cbx_questions record, as Rovexo\CbxCore\Catalog\Models\QuestionsModel::getRecord() returns it. */
interface ConfigboxRecordQuestion {
	/** Answer layout — How a `radiobuttons` or `images` question lays out its answers in the configurator. `grid` (the default): tiles side by side, as many in a row as the column fits. `row`: one answer per row with the price at the right edge. `compact`: small buttons as wide as their text. `pictures`: large pictures, one to three in a row; a question without answer pictures shows as `grid`. Presentation only. [varchar(16) NOT NULL; logical: enum; applies when question_type in [images, radiobuttons]] */
	answer_layout: string;
	/** Use as product title — Whether the selected answer replaces the product name in cart lines, quotes and order confirmations. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento); applies when question_type not ['calculatedinfo']] */
	asproducttitle: string;
	/** On becoming applicable — What the engine does to this question's selection when its rule starts holding: `none` leaves it unanswered, `select_default` picks the answer flagged default, `select_any` picks the first available one. [varchar(50) NOT NULL; logical: enum; applies when question_type not ['calculatedinfo'] and rules is set] */
	behavior_on_activation: string;
	/** On engine-driven change — Whether the customer is asked to confirm when the engine changes this question's selection as a side effect of another choice. `silent` changes it and reports the change in `autoChanges`; `confirm` returns `needsConfirmation` and changes nothing until the call is repeated with `confirmed=1`. [varchar(50) NOT NULL; logical: enum; applies when question_type not ['calculatedinfo']] */
	behavior_on_changes: string;
	/** On selection becoming impossible — What happens to an existing selection that a later choice has made invalid: `deselect` clears it, `replace_with_default` substitutes the default answer, `replace_with_any` substitutes the first available one. The result is reported in `autoChanges`. [varchar(50) NOT NULL; logical: enum; applies when question_type not ['calculatedinfo']] */
	behavior_on_inconsistency: string;
	/** Price calculation — Calculation producing this question's price from the customer's input. Applies to free-input questions - answer-based questions price through their answers. [int unsigned NULL; references calculation; applies when question_type in [slider, textarea, textbox]] */
	calcmodel: number | null;
	calcmodel_display_value: string | null;
	/** Maximum calculation — Calculation producing the upper bound, when `set_max_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration. [int unsigned NULL; form-required; references calculation; applies when set_max_value in [calculated]] */
	calcmodel_id_max_val: number | null;
	calcmodel_id_max_val_display_value: string | null;
	/** Minimum calculation — Calculation producing the lower bound, when `set_min_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration. [int unsigned NULL; form-required; references calculation; applies when set_min_value in [calculated]] */
	calcmodel_id_min_val: number | null;
	calcmodel_id_min_val_display_value: string | null;
	/** Recurring price calculation — Calculation producing the recurring (subscription) price. Only used when the product has recurring pricing enabled. [int unsigned NULL; references calculation; applies when joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing in [1] and question_type in [slider, textarea, textbox]] */
	calcmodel_recurring: number | null;
	calcmodel_recurring_display_value: string | null;
	/** Weight calculation — Calculation producing this question's contribution to the configuration's total weight, used for shipping. [int unsigned NULL; references calculation; applies when question_type in [slider, textarea, textbox]] */
	calcmodel_weight: number | null;
	calcmodel_weight_display_value: string | null;
	/** Stop checkout on outdated date — Whether a cart holding a date outside the minimum or maximum date by now is refused at checkout until the date is changed. Without a minimum or maximum date there is nothing to refuse. Unset means yes. [varchar(1) NULL; logical: boolean; applies when question_type in [calendar]] */
	calendar_blocks_checkout: string | null;
	/** Maximum date calculation — The calculation returning the latest selectable date, when `calendar_validation_type_max` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question's date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit. [int unsigned NULL; form-required; references calculation; applies when calendar_validation_type_max in [calculated]] */
	calendar_calc_max: number | null;
	calendar_calc_max_display_value: string | null;
	/** Minimum date calculation — The calculation returning the earliest selectable date, when `calendar_validation_type_min` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question's date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit. [int unsigned NULL; form-required; references calculation; applies when calendar_validation_type_min in [calculated]] */
	calendar_calc_min: number | null;
	calendar_calc_min_display_value: string | null;
	/** Maximum date — The latest selectable date as YYYY-MM-DD, when `calendar_validation_type_max` is `date`. [date NULL; form-required; applies when calendar_validation_type_max in [date]] */
	calendar_date_max: string | null;
	/** Minimum date — The earliest selectable date as YYYY-MM-DD, when `calendar_validation_type_min` is `date`. [date NULL; form-required; applies when calendar_validation_type_min in [date]] */
	calendar_date_min: string | null;
	/** Maximum date offset — Days from today for the latest selectable date. 0 is today, 1 is tomorrow. [int NULL; form-required; applies when calendar_validation_type_max in [days]] */
	calendar_days_max: number | null;
	/** Minimum date offset — Days from today for the earliest selectable date. 0 is today, 1 is tomorrow. [int NULL; form-required; applies when calendar_validation_type_min in [days]] */
	calendar_days_min: number | null;
	/** First day of week — Which weekday the calendar picker starts on. Presentation only; it does not constrain what a customer may pick. [varchar(50) NULL; logical: enum; applies when question_type in [calendar]] */
	calendar_first_day: string | null;
	/** Maximum date mode — How the latest date a customer may pick is determined. `days` counts from today by `calendar_days_max`, `date` is the fixed day in `calendar_date_max`, `calculated` the date `calendar_calc_max` returns; `none` sets no upper bound. The store refuses a date beyond it, whoever sends it. [varchar(50) NULL; logical: enum; applies when question_type in [calendar]] */
	calendar_validation_type_max: string | null;
	/** Minimum date mode — How the earliest date a customer may pick is determined. `days` counts from today by `calendar_days_min`, `date` is the fixed day in `calendar_date_min`, `calculated` the date `calendar_calc_min` returns; `none` sets no lower bound. The store refuses a date beyond it, whoever sends it. [varchar(50) NULL; logical: enum; applies when question_type in [calendar]] */
	calendar_validation_type_min: string | null;
	/** Choice list — Newline-separated values for a `choices` question, rendered as radio buttons. Unlike answer-based questions these carry no price, no rules and no ids - the stored selection is the literal text. [text NOT NULL; applies when question_type in [choices]] */
	choices: string;
	/** Default value — Pre-filled value for a free-input question, applied when the configuration starts. Only used when `prefill_on_init` is set. For an answer-based question use the answer's own default flag instead. [text NOT NULL; applies when prefill_on_init in [1]] */
	default_value: string;
	/** Description placement — How the question's description is presented - inline under the title, or behind a tooltip. [varchar(50) NOT NULL; logical: enum] */
	desc_display_method: string;
	/** Description — Explanatory text shown with the question in the configurator. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	description: string | null;
	description_de_DE: string;
	description_en_GB: string;
	/** Rendering while inapplicable — Whether a question whose rule does not hold is hidden entirely or shown greyed out. Affects the storefront only - the API always reports it with `applies:false`. [varchar(50) NOT NULL; logical: enum; applies when rules is set] */
	display_while_disabled: string;
	/** Entry is the quantity ordered — Text box only. When set, the entry (a whole number, at least 1) is the cart line's quantity: the cart line follows it, a quantity change in the cart writes it back through the engine, and calculations read it as the question's number. Prices stay per piece; the cart multiplies by the quantity. [varchar(1) NOT NULL; logical: boolean; applies when question_type in [textbox]] */
	drives_cart_quantity: string;
	/** Image — Illustration shown with the question. The record also carries `el_image_href` and `el_image_path`, both read-only. [varchar(255) NOT NULL] */
	el_image: string;
	el_image_href: string;
	el_image_path: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Calculation 1 of the text — The calculation whose result `{result1}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash. [int unsigned NULL; references calculation; applies when question_type in [calculatedinfo]] */
	info_calculation_1: number | null;
	info_calculation_1_display_value: string | null;
	/** Calculation 2 of the text — The calculation whose result `{result2}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash. [int unsigned NULL; references calculation; applies when info_calculation_1 is set and question_type in [calculatedinfo]] */
	info_calculation_2: number | null;
	info_calculation_2_display_value: string | null;
	/** Calculation 3 of the text — The calculation whose result `{result3}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash. [int unsigned NULL; references calculation; applies when info_calculation_2 is set and question_type in [calculatedinfo]] */
	info_calculation_3: number | null;
	info_calculation_3_display_value: string | null;
	/** Calculation 4 of the text — The calculation whose result `{result4}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash. [int unsigned NULL; references calculation; applies when info_calculation_3 is set and question_type in [calculatedinfo]] */
	info_calculation_4: number | null;
	info_calculation_4_display_value: string | null;
	/** Calculation 5 of the text — The calculation whose result `{result5}` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash. [int unsigned NULL; references calculation; applies when info_calculation_4 is set and question_type in [calculatedinfo]] */
	info_calculation_5: number | null;
	info_calculation_5_display_value: string | null;
	/** Decimal places of {result1} — How many decimal places `{result1}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when info_calculation_1 is set and question_type in [calculatedinfo]] */
	info_decimals_1: number | null;
	/** Decimal places of {result2} — How many decimal places `{result2}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when info_calculation_2 is set and question_type in [calculatedinfo]] */
	info_decimals_2: number | null;
	/** Decimal places of {result3} — How many decimal places `{result3}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when info_calculation_3 is set and question_type in [calculatedinfo]] */
	info_decimals_3: number | null;
	/** Decimal places of {result4} — How many decimal places `{result4}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when info_calculation_4 is set and question_type in [calculatedinfo]] */
	info_decimals_4: number | null;
	/** Decimal places of {result5} — How many decimal places `{result5}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when info_calculation_5 is set and question_type in [calculatedinfo]] */
	info_decimals_5: number | null;
	/** Decimal places of {weight} — How many decimal places `{weight}` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4. [tinyint unsigned NULL; applies when question_type in [calculatedinfo]] */
	info_decimals_weight: number | null;
	/** Text with placeholders — What a `calculatedinfo` question shows, as HTML. `{result1}` stands for the result of `info_calculation_1`, `{result2}` for `info_calculation_2` and so on, `{weight}` for the weight of one piece as configured, each followed by its unit (`info_unit_1` ..., `info_unit_weight`). The values follow every selection. A placeholder without its calculation is refused. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when question_type in [calculatedinfo]] */
	info_text: string | null;
	info_text_de_DE: string;
	info_text_en_GB: string;
	/** Unit of {result1} — The unit shown after the value of `{result1}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when info_calculation_1 is set and question_type in [calculatedinfo]] */
	info_unit_1: string | null;
	info_unit_1_de_DE: string;
	info_unit_1_en_GB: string;
	/** Unit of {result2} — The unit shown after the value of `{result2}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when info_calculation_2 is set and question_type in [calculatedinfo]] */
	info_unit_2: string | null;
	info_unit_2_de_DE: string;
	info_unit_2_en_GB: string;
	/** Unit of {result3} — The unit shown after the value of `{result3}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when info_calculation_3 is set and question_type in [calculatedinfo]] */
	info_unit_3: string | null;
	info_unit_3_de_DE: string;
	info_unit_3_en_GB: string;
	/** Unit of {result4} — The unit shown after the value of `{result4}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when info_calculation_4 is set and question_type in [calculatedinfo]] */
	info_unit_4: string | null;
	info_unit_4_de_DE: string;
	info_unit_4_en_GB: string;
	/** Unit of {result5} — The unit shown after the value of `{result5}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when info_calculation_5 is set and question_type in [calculatedinfo]] */
	info_unit_5: string | null;
	info_unit_5_de_DE: string;
	info_unit_5_en_GB: string;
	/** Unit of {weight} — The unit shown after the value of `{weight}`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when question_type in [calculatedinfo]] */
	info_unit_weight: string | null;
	info_unit_weight_de_DE: string;
	info_unit_weight_en_GB: string;
	/** Accepted input — What a free-input question accepts: `integer`, `decimal`, or `plaintext` for unrestricted text. Only enforced when `validate` is set. [varchar(50) NOT NULL; logical: enum; applies when validate in [1]] */
	input_restriction: string;
	/** Internal name — Stable identifier for this question, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers. Changing it breaks any formula that refers to it. [varchar(255) NOT NULL] */
	internal_name: string;
	/** Maximum value — Highest value accepted, when `set_max_value` is `static`. [decimal(20,8) NULL; form-required; applies when set_max_value in [static]] */
	maxval: number | null;
	/** Minimum value — Lowest value accepted, when `set_min_value` is `static`. [decimal(20,8) NULL; form-required; applies when set_min_value in [static]] */
	minval: number | null;
	/** Price multiplier — Factor applied to the result of `calcmodel`. 1 leaves the calculated price unchanged. [float NOT NULL; applies when calcmodel is set] */
	multiplicator: number;
	/** Pos. — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Configurator page — The page this question belongs to. A question's product is the product of its page; moving a question between products is not supported. [int unsigned NOT NULL; form-required; references page] */
	page_id: number;
	page_id_display_value: string | null;
	joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing: string | null;
	joinedby_page_id_to_pages_product_id: number | null;
	joinedby_page_id_to_pages_product_id_display_value: string | null;
	joinedby_page_id_to_pages_product_published: string | null;
	joinedby_page_id_to_pages_product_title: string | null;
	joinedby_page_id_to_pages_visualization_type: string | null;
	/** Prefill on start — Whether `default_value` is written into the configuration when it starts. Off leaves the question unanswered. [varchar(1) NOT NULL; logical: boolean; applies when question_type in [choices, colorpicker, ralcolorpicker, slider, textarea, textbox]] */
	prefill_on_init: string;
	/** Active — With this setting you can add the question, but have it disabled for now. [int NOT NULL; logical: boolean] */
	published: string;
	/** CSS classes — Space-separated classes added to this question's wrapper element in the storefront. Presentation only. [varchar(255) NOT NULL] */
	question_css_classes: string;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox; readable in templates and formulas as `question_custom_1`. [varchar(255) NOT NULL] */
	question_custom_1: string;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_2`. [varchar(255) NOT NULL] */
	question_custom_2: string;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_3`. [varchar(255) NOT NULL] */
	question_custom_3: string;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_4`. [varchar(255) NOT NULL] */
	question_custom_4: string;
	/** Custom translatable field 1 — Free-text slot carrying one value per active language. Not interpreted by ConfigBox. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	question_custom_translatable_1: string | null;
	question_custom_translatable_1_de_DE: string;
	question_custom_translatable_1_en_GB: string;
	/** Custom translatable field 2 — Free-text slot carrying one value per active language. Not interpreted by ConfigBox. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	question_custom_translatable_2: string | null;
	question_custom_translatable_2_de_DE: string;
	question_custom_translatable_2_en_GB: string;
	/** Input type — Which input the configurator renders, and therefore what a selection means. `radiobuttons`, `dropdown`, `images` and `checkbox` take an answer id; `textbox`, `textarea`, `slider`, `calendar`, `colorpicker`, `ralcolorpicker` and `choices` take a literal value; `upload` takes a file; `calculatedinfo` takes nothing, it shows `info_text` with calculated values in it. This list may be extended by installed CUSTOM types (their values come from the customization's views/question_* folders); a custom type declares its own selection semantics — read the question projection's `selectionFormat`/`selectionSchema` for the exact value shape. Fields that apply only to one type are ignored for the others. Fixed once the question is saved: a saved question can only change to a type that reads the same kind of selection and declares the same fields - `radiobuttons`, `dropdown`, `images` and `checkbox` among themselves, `textbox`, `textarea` and `choices` among themselves, a custom type whatever its class declares - because the question's rules, formulas and settings are written against what its selection is. Any other change is refused; create a new question instead. [varchar(50) NOT NULL; logical: enum] */
	question_type: string;
	/** Required — Whether the configuration can be completed while this question is unanswered. A required question that a rule has disabled does not block completion - only questions that currently apply do. [varchar(1) NOT NULL; logical: boolean; applies when question_type not ['calculatedinfo']] */
	required: string;
	/** Visibility rule — Condition deciding whether this question applies. Empty means it always applies. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. Read `GET /configuratorpage/explainQuestion` to see why a rule currently holds or fails. [text NOT NULL; logical: json] */
	rules: string;
	/** Maximum source — Where the upper bound comes from. `static` uses `maxval`; `calculated` uses the calculation in `calcmodel_id_max_val` and is re-evaluated as other answers change; `none` sets no upper bound. [varchar(50) NOT NULL; logical: enum; applies when input_restriction in [decimal, integer]] */
	set_max_value: string;
	/** Minimum source — Where the lower bound comes from. `static` uses `minval`; `calculated` uses the calculation in `calcmodel_id_min_val` and is re-evaluated as other answers change; `none` sets no lower bound. [varchar(50) NOT NULL; logical: enum; applies when input_restriction in [decimal, integer]] */
	set_min_value: string;
	/** Show in summaries — Whether this question appears in cart lines, quotes and order confirmations. `GET /cart/getCart` returns only the questions with this set - read `getConfiguration` for the complete configuration. [varchar(1) NOT NULL; logical: boolean; applies when question_type not ['calculatedinfo']] */
	show_in_overview: string;
	/** Show unit — Whether the `unit` text is rendered next to the input. [varchar(1) NOT NULL; logical: boolean; applies when question_type in [choices, slider, textarea, textbox]] */
	show_unit: string;
	/** Height calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping. [int unsigned NULL; references calculation; applies when question_type in [slider, textarea, textbox]] */
	size_height_calc: number | null;
	size_height_calc_display_value: string | null;
	/** Length calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping. [int unsigned NULL; references calculation; applies when question_type in [slider, textarea, textbox]] */
	size_length_calc: number | null;
	size_length_calc_display_value: string | null;
	/** Effect on the size — How the sides given here change the size of one piece: `adds` adds them to the product's size, `at_least` makes each side at least that long. All `adds` are applied before the largest `at_least`. [varchar(16) NOT NULL; logical: enum; applies when question_type in [slider, textarea, textbox]] */
	size_mode: string;
	/** Width calculation — Calculation producing what this question does to this side of one piece (see `size_mode`), in the store's length unit, used for shipping. [int unsigned NULL; references calculation; applies when question_type in [slider, textarea, textbox]] */
	size_width_calc: number | null;
	size_width_calc_display_value: string | null;
	/** Slider step — Increment the slider moves in. With a range of 0-100 and a step of 25 the customer can pick 0, 25, 50, 75 or 100. [float unsigned NOT NULL; applies when question_type in [slider]] */
	slider_steps: number;
	/** Show in configurator — Whether this question is rendered at all. Off makes it a computed value that still prices and still participates in rules, but that the customer never sees. [varchar(1) NOT NULL; logical: boolean; applies when calcmodel is set] */
	text_calcmodel: string;
	/** Lines shown — How many lines high a `textarea` question's field is (1-50). It does not limit what is typed. Null: the usual height. Presentation only. [tinyint unsigned NULL; applies when question_type in [textarea]] */
	textarea_rows: number | null;
	/** Title — The question as the customer reads it, shown as its heading and in summaries. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
	/** Title placement — Where the question's title is rendered relative to its input, or whether it is rendered at all. [varchar(50) NOT NULL; logical: enum] */
	title_display: string;
	/** Unit of measurement — Unit rendered beside the input, e.g. `mm` or `kg`. Display only - it does not convert or validate anything. Shown only when `show_unit` is set. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when show_unit in [1]] */
	unit: string | null;
	unit_de_DE: string;
	unit_en_GB: string;
	/** Allowed extensions — Comma-separated file extensions accepted by an `upload` question, e.g. `gif, jpg, png`. Empty allows any extension - validate on your own side if that matters. [varchar(255) NOT NULL; applies when question_type in [upload]] */
	upload_extensions: string;
	/** Allowed MIME types — Comma-separated MIME types accepted by an `upload` question, e.g. `image/gif, image/jpeg`. Checked in addition to the extension list. [varchar(255) NOT NULL; applies when question_type in [upload]] */
	upload_mime_types: string;
	/** Maximum upload size — Largest accepted file, in megabytes. 0 or empty means no limit from ConfigBox - the host's PHP upload limits still apply and are usually lower. [float unsigned NOT NULL; applies when question_type in [upload]] */
	upload_size_mb: number;
	/** Restrict input — Whether free-input values are checked against `input_restriction` and the min/max settings. With this off those fields are ignored. [varchar(1) NOT NULL; logical: boolean; applies when question_type in [choices, slider, textarea, textbox]] */
	validate: string;
}

/** One #__cbx_quote record, as Rovexo\CbxCore\Sales\Models\QuoteModel::getRecord() returns it. */
interface ConfigboxRecordQuote {
	/** Raised by — The party that authored the quote. [int unsigned NULL; form-required; references party] */
	author_party_id: number | null;
	/** Billing address — Address used for invoicing. A frozen reference - editing the address record does not rewrite a document that already used it. [int unsigned NULL; references address] */
	billing_address_id: number | null;
	/** Note from the buyer — What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request. [varchar(255) NULL] */
	buyer_note: string | null;
	/** Buyer type — Whether the buyer said they buy as a private person (`private`: a consumer - prices with VAT, the consumer texts and the right of withdrawal) or for a company (`company`), frozen when the quote was made; it never changes with the customer afterwards. Carried into the order when the quote is accepted - no switch at acceptance. Null for quotes made before this was recorded: then the old guess applies (a company name or VAT ID on the billing address, an intra-EU VAT-free delivery, PunchOut, a company account or sales partner make a business). [varchar(16) NULL; logical: enum] */
	buyer_type: string | null;
	/** Buyer type source — Where `buyerType` came from: `checkout`, `quote_request`, `quote` (taken from the accepted quote), `company_account`, `partner`, `punchout`, `store_fixed` (the store sells to one side only), `staff`, `store` (a store's own code). [varchar(24) NULL] */
	buyer_type_source: string | null;
	/** Discount from the cart — The customer-group discount the cart carried, a fixed amount. The quote's discount is this plus discount_pct of the lines' net. [decimal(20,4) NULL] */
	cart_discount: number | null;
	/** Commission — Agent commission on this quote, as a percentage of its value. [decimal(5,2) NULL] */
	commission_pct: number | null;
	/** Commission — What the sales partner earns as commission: each line's net value at the store's price times the percentage frozen onto the line. Empty without a sales partner. [decimal(20,4) NULL] */
	commission_total: number | null;
	/** Converted to order — The sales order this quote became when it was accepted. Empty while the quote is still open. [int unsigned NULL] */
	converted_order_id: number | null;
	/** Cost centre — The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it. [varchar(255) NULL] */
	cost_center: string | null;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Created by — The party that raised this record - an agent, or the customer themselves. [int unsigned NULL] */
	created_by_party_id: number | null;
	/** Currency code — ISO 4217 code the document's amounts are expressed in, frozen with the document - never relabelled when the store's currency is edited later. [char(3) NOT NULL] */
	currency: string;
	/** Currency — ID of the currency (see /currencies) every amount of the quote is in. Writable only while the quote is a draft (status draft, no approval pending); a quote that has been sent or requested keeps its currency - a change is refused with 422. [int unsigned NULL] */
	currency_id: number | null;
	/** Exchange rate — The currency's rate against the base currency when the quote was made (amount = base amount x rate). Empty for an old quote in another currency than the base one, whose rate was not recorded. [decimal(10,5) NULL] */
	currency_rate: number | null;
	/** Customer — The party this quote is for. [int unsigned NULL; form-required; references party] */
	customer_party_id: number | null;
	/** Customer reference — The buyer's own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it. [varchar(255) NULL] */
	customer_reference: string | null;
	/** Customer not disclosed — True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner's own person, not the end customer. Set when the document is raised. [tinyint(1) NOT NULL; logical: boolean] */
	customer_undisclosed: string;
	/** Deal closed — When the deal was won or lost - empty while it is open. [datetime NULL] */
	deal_closed_at: string | null;
	/** Deal expected close date — When the sales partner expects to close the deal. Pipedrive expected_close_date, Salesforce CloseDate. [date NULL] */
	deal_expected_close_date: string | null;
	/** Deal lost — When the deal was lost. [datetime NULL] */
	deal_lost_at: string | null;
	/** Deal lost reason — Why the sales partner lost the deal, in its words. Empty unless the deal is lost. [varchar(255) NULL] */
	deal_lost_reason: string | null;
	/** Deal win probability — Win probability in percent: the stage's default when the deal moved there, 100 when won, 0 when lost. [tinyint unsigned NULL] */
	deal_probability: number | null;
	/** Deal stage changed — When the deal last moved to another stage. [datetime NULL] */
	deal_stage_changed_at: string | null;
	/** Deal stage — ID of the deal stage (entity deal-stage) the sales partner's deal is in. Empty for a quote no sales partner raised. Pipedrive stage_id; the stage's key maps to Salesforce StageName. [int unsigned NULL] */
	deal_stage_id: number | null;
	/** Deal status — `open`, `won` or `lost` - the sales partner's outcome with its customer, separate from `status` (the quote's own lifecycle). A quote that became an order is won. Empty for a quote no sales partner raised. [varchar(16) NULL; logical: enum] */
	deal_status: string | null;
	/** Deal won — When the deal was won - marked won, or the quote became an order. [datetime NULL] */
	deal_won_at: string | null;
	/** Discount — The quote's own discount in percent (0 to 100) of the lines' net after their prices, on top of any customer-group discount from the cart (cart_discount); total_discount is the sum. Changeable while the quote is open and the store setting quote_own_line_prices is on; refused otherwise. [decimal(5,2) NULL] */
	discount_pct: number | null;
	/** Discount reason — Why the discount was granted. Free text, for audit. [varchar(255) NULL] */
	discount_reason: string | null;
	/** Handed over at — When the quote was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was. [datetime NULL] */
	handed_over_at: string | null;
	/** Handed over from — The party (a member of a buying company) whose quote this was before a company administrator took them out of the company account. The quote then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a quote that was never handed over. [int unsigned NULL] */
	handed_over_from_party_id: number | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** List total, gross — The list total with tax. [decimal(20,4) NULL] */
	list_total_gross: number | null;
	/** List total, net — The lines at their list prices - what the products calculated - before any discount. The quote's totals are at the store's prices, which are the approver prices where one was set. [decimal(20,4) NULL] */
	list_total_net: number | null;
	/** List total, tax — The tax on the list total, at the lines' rates. [decimal(20,4) NULL] */
	list_total_tax: number | null;
	/** Overage share — The sales partner's share of what it charges its customer above the store's price. Zero while the partner has entered no customer prices. [decimal(20,4) NULL] */
	overage_total: number | null;
	/** Partner's total to its customer, gross — What the sales partner charges its customer, with tax. Empty while the partner has entered no prices. [decimal(20,4) NULL] */
	partner_total_gross: number | null;
	/** Partner's net total to its customer — Net total at the prices the sales partner charges its own customer. Empty while the partner has entered none; the store's totals are never changed by it. [decimal(20,4) NULL] */
	partner_total_net: number | null;
	/** Partner's total to its customer, tax — The tax on what the sales partner charges its customer, at the lines' rates. Empty while the partner has entered no prices. [decimal(20,4) NULL] */
	partner_total_tax: number | null;
	/** Pricing mode — How the quote gets its prices. `auto` (automatic pricing): calculated when it was raised. `on_request` (manual pricing): the buyer sees no prices until the store sets and releases them, which moves `status` from `requested` (Price requested) to `sent` (Awaiting acceptance). [varchar(16) NOT NULL; logical: enum] */
	pricing_mode: string;
	/** Quote number — Human-readable reference shown to the customer. Assigned on creation and unique per store. [varchar(40) NOT NULL] */
	quote_number: string;
	/** Prices released at — When the store released the prices of a quote priced on request. Empty for a quote that was calculated, and for one still waiting. [datetime NULL] */
	released_at: string | null;
	/** Prices released by — Id of the person (the host system's user account) who released the prices - in the back office, on the website's pricing or approvals page. Empty when the prices were calculated, or released by an API token or the command line, which act for no person. [int unsigned NULL] */
	released_by_user_id: number | null;
	/** Released in the back office — True when the prices were released by a back-office user (Magento's admin user), whose id releasedById is then. Always false where back-office users and website accounts are one (Joomla, WordPress). [tinyint(1) unsigned NOT NULL; logical: boolean] */
	released_in_back_office: string;
	/** Prices requested at — When the buyer asked for prices of a quote priced by hand (the last time, after an amendment). Empty for a quote priced automatically. [datetime NULL] */
	requested_at: string | null;
	/** Sales partner — ID of the sales partner (the company) that raised the quote for a customer of its own. Empty when the buyer raised it for themselves. [int unsigned NULL; references company] */
	sales_partner_id: number | null;
	/** Delivery address — Address used for delivery. A frozen reference. [int unsigned NULL; references address] */
	shipping_address_id: number | null;
	/** Source — Where this record came from: the storefront, an import, or someone creating it by hand. [varchar(16) NOT NULL; logical: enum] */
	source: string;
	/** Status — Where the document stands in its lifecycle. [varchar(16) NOT NULL; logical: enum] */
	status: string;
	/** VAT treatment — How the quote is taxed, decided when it was made. `domestic`: delivered in the store's own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer's country). `exempt`: VAT-free by the country settings of a store outside the EU. `customer_exempt`: the customer holds a valid tax exemption certificate (no tax; the certificate is named in the document's `taxPlace`). Empty for documents made before the rules were recorded. [varchar(32) NULL; logical: enum] */
	tax_treatment: string | null;
	/** Discount total — Total reduction applied across the quote. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_discount: number;
	/** Gross total — Net total plus tax total. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_gross: number;
	/** Net total — Sum of the line totals before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_net: number;
	/** Tax total — Sum of the tax amounts across the lines. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_tax: number;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** Valid until — The last day the quote can be accepted (through the end of that day in the store's time zone); after it the quote is expired and can only be copied. Empty means it does not expire. [date NULL] */
	valid_until: string | null;
	/** VAT ID check record — The stored check (the name and address VIES has on record are kept there). Engine-owned. [int unsigned NULL] */
	vat_id_check_id: number | null;
	/** VIES consultation number — The consultation number (requestIdentifier) VIES gave for the check - the proof that it was made. Only a check that named the store's own VAT ID gets one; null otherwise. [varchar(64) NULL] */
	vat_id_check_ref: string | null;
	/** VAT ID check — What the VIES check of the buyer's VAT ID said when the quote was taxed: `valid` (VIES confirmed the VAT ID), `invalid`, `unavailable` (VIES did not answer - VAT charged unless the store accepts and flags; checked again by the scheduled job), `bad_input` (not shaped as a VAT ID of its country), `unsupported` (no service checks IDs of that country), `unchecked`. Null when the quote needed no check (no intra-Community exemption was in question). [varchar(16) NULL; logical: enum] */
	vat_id_check_status: string | null;
	/** VAT ID checked at — When the VIES check was made (UTC). [datetime NULL] */
	vat_id_checked_at: string | null;
	/** VAT ID not verified — True when the quote would have been a VAT-free intra-Community supply but VIES did not confirm the VAT ID when it was made. VAT was charged - unless the store's policy is to accept and flag. Stays true after a later re-check confirms the ID: the quote was made without the confirmation. [tinyint unsigned NOT NULL; logical: boolean] */
	vat_id_not_verified: string;
}

/** One #__cbx_quote_line record, as Rovexo\CbxCore\Sales\Models\QuoteLineModel::getRecord() returns it. */
interface ConfigboxRecordQuoteLine {
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Line total — Unit price times quantity, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	line_total_net: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Overridden by party — Internal reference, set programmatically rather than through a form. [int unsigned NULL] */
	overridden_by_party_id: number | null;
	/** Override reason — Why the manual price was applied. Free text, for audit. [varchar(255) NULL] */
	override_reason: string | null;
	/** Manual price — Unit price set by hand, replacing the configured one. Empty means the configured price stands. [decimal(20,4) NULL] */
	price_override_net: number | null;
	/** Product — The product this line sells. A reference for reporting only - the line carries its own frozen price and configuration, so changing the product does not alter it. [int unsigned NULL] */
	product_id: number | null;
	/** Quantity — Units ordered on this line. [int unsigned NOT NULL] */
	quantity: number;
	/** Quote — The quote this line belongs to. [int unsigned NULL; form-required; references quote] */
	quote_id: number | null;
	quote_id_display_value: string | null;
	/** Tax amount — Tax charged on this line. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	tax_amount: number;
	/** Tax behaviour — Whether the stored prices are net of tax or inclusive of it. [varchar(50) NOT NULL; logical: enum] */
	tax_behavior: string;
	/** Tax category — Category deciding which rate applies, as used by the tax engine. [varchar(255) NULL] */
	tax_category: string | null;
	/** Tax rate — Rate applied to this line, as a percentage. [decimal(7,4) NOT NULL] */
	tax_rate: number;
	/** Tax status — Whether the line is taxable, exempt or zero-rated. [varchar(50) NOT NULL; logical: enum] */
	tax_status: string;
	/** Taxability reason — Why the line was taxed as it was - the exemption or rule the tax engine applied. [varchar(255) NULL] */
	taxability_reason: string | null;
	/** Taxable amount — Portion of the line the tax rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	taxable_amount: number;
	/** Unit price — Price of one unit before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	unit_price_net: number;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_quote_line_config record, as Rovexo\CbxCore\Sales\Models\QuoteLineConfigModel::getRecord() returns it. */
interface ConfigboxRecordQuoteLineConfig {
	/** Answer — The answer chosen, for answer-based questions. Empty for free input. [int unsigned NULL] */
	answer_id: number | null;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Line — The document line this selection belongs to. [int unsigned NULL; form-required; references quote-line] */
	line_id: number | null;
	line_id_display_value: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL] */
	ordering: number;
	/** Displayed value — The selection as it read to the customer at the time, frozen for reprinting the document. [text NULL] */
	output_value: string | null;
	/** Price contribution — What this selection added to the line, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	price_net: number;
	/** Question — The question that was answered. A frozen reference: renaming or deleting the question does not alter this record. [int unsigned NULL] */
	question_id: number | null;
	/** Shown in summaries — Whether this selection appeared in customer-facing summaries, frozen from the question's setting at the time. [varchar(1) NOT NULL; logical: boolean] */
	show_in_overviews: string;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** Stored value — The raw selection as the engine recorded it - an answer id, or the literal input. [text NULL] */
	value: string | null;
	/** Weight contribution — What this selection added to the line's weight. [decimal(20,3) NOT NULL] */
	weight: number;
}

/** One #__cbx_quote_tax_rate record, as Rovexo\CbxCore\Sales\Models\QuoteTaxRateModel::getRecord() returns it. */
interface ConfigboxRecordQuoteTaxRate {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Jurisdiction — Taxing authority the rate belongs to, e.g. a country or state. [varchar(255) NOT NULL] */
	jurisdiction: string;
	/** Line — The line this rate applies to. Empty when it applies to the document as a whole. [int unsigned NULL; references quote-line] */
	line_id: number | null;
	line_id_display_value: string | null;
	/** Quote — The quote this tax rate belongs to - one row per rate the quote charges, frozen when the quote was priced. [int unsigned NULL; form-required; references quote] */
	quote_id: number | null;
	quote_id_display_value: string | null;
	/** Rate — The rate in percent, e.g. 20.0000 for 20 %. [decimal(7,4) NOT NULL] */
	rate: number;
	/** Tax amount — Amount charged at this rate. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	tax_amount: number;
	/** Tax name — Name of the tax as it appears on the document, e.g. `VAT`. [varchar(255) NOT NULL] */
	tax_name: string;
	/** Taxable amount — Amount the rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	taxable_amount: number;
}

/** One #__cbx_regional_sales_manager record, as Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel::getRecord() returns it. */
interface ConfigboxRecordRegionalSalesManager {
	/** Created at — When the record was created (UTC). [datetime NULL] */
	created_at: string | null;
	/** Name — First and last name together. Written by the system from the two name fields. Read-only. [varchar(255) NOT NULL] */
	display_name: string;
	/** E-mail — The manager's e-mail address, shown to the partners they look after. [varchar(255) NULL] */
	email: string | null;
	/** First name — The manager's first name. [varchar(255) NOT NULL; form-required] */
	first_name: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Last name — The manager's last name. [varchar(255) NOT NULL; form-required] */
	last_name: string;
	/** Notes — Internal notes about the manager. Never shown to partners. [varchar(255) NULL] */
	notes: string | null;
	/** Phone — The manager's phone number. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL] */
	phone: string | null;
	/** Back-office user — ID of the host's back-office user who is this manager (Joomla user, WordPress user, Magento admin user - not a storefront customer). While set, that user sees only this manager's sales partners in the back office, unless they hold the host's highest privilege. Empty for a contact who does not sign in. A user can be linked to one manager. [int unsigned NULL] */
	platform_user_id: number | null;
	/** Active — Whether the manager can be chosen for a sales partner. [tinyint(1) NOT NULL; logical: boolean] */
	published: string;
	/** Updated at — When the record was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_reviews record, as Rovexo\CbxCore\Store\Models\ReviewsModel::getRecord() returns it. */
interface ConfigboxRecordReview {
	/** Comment — The review text. [text NOT NULL; form-required] */
	comment: string;
	/** Submitted — When the review was left. [datetime NULL] */
	date_created: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Language — The language of the review. The language is automatically determined by the site language at the time of writing. [varchar(5) NULL; form-required] */
	language_tag: string | null;
	/** Reviewer — Name shown with the review. [varchar(255) NOT NULL; form-required] */
	name: string;
	/** Product — The product being reviewed. [int unsigned NULL; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Rating — Score given, on the store's review scale. [decimal(2,1) NOT NULL] */
	rating: number;
}

/** One #__cbx_order record, as Rovexo\CbxCore\Sales\Models\SalesOrderModel::getRecord() returns it. */
interface ConfigboxRecordSalesOrder {
	/** Raised by — The party that authored the order. [int unsigned NULL; form-required; references party] */
	author_party_id: number | null;
	/** Billing address — Address used for invoicing. A frozen reference - editing the address record does not rewrite an order that already used it. [int unsigned NULL; references address] */
	billing_address_id: number | null;
	/** Note from the buyer — What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request. [varchar(255) NULL] */
	buyer_note: string | null;
	/** Buyer reference — EN 16931 BT-10: the reference the buyer wants on its e-invoice; for German public-sector buyers the Leitweg-ID that XRechnung requires. Empty: the customer's company's buyer reference is used. [varchar(255) NULL] */
	buyer_reference: string | null;
	/** Buyer type — Whether the buyer said they buy as a private person (`private`: a consumer - prices with VAT, the consumer texts and the right of withdrawal) or for a company (`company`), frozen when the order was made; it never changes with the customer afterwards. Staff can correct it with a required reason; the prices stay. Null for orders made before this was recorded: then the old guess applies (a company name or VAT ID on the billing address, an intra-EU VAT-free delivery, PunchOut, a company account or sales partner make a business). [varchar(16) NULL; logical: enum] */
	buyer_type: string | null;
	/** Buyer type correction reason — Why staff corrected `buyerType` (required with a correction, also in the staff activity). Null when it was never corrected. [varchar(500) NULL] */
	buyer_type_note: string | null;
	/** Buyer type source — Where `buyerType` came from: `checkout`, `quote_request`, `quote` (taken from the accepted quote), `company_account`, `partner`, `punchout`, `store_fixed` (the store sells to one side only), `staff`, `store` (a store's own code), `correction` (staff corrected it, see `buyerTypeNote`). [varchar(24) NULL] */
	buyer_type_source: string | null;
	/** Carrier — Who delivers the order (free text, 64 characters). Goes into the cXML ShipNoticeRequest for an order that came from a purchasing system. [varchar(64) NULL] */
	carrier: string | null;
	/** Discount from the cart — The customer-group discount the cart carried, a fixed amount. The order's discount is this plus discount_pct of the lines' net. [decimal(20,4) NULL] */
	cart_discount: number | null;
	/** Commission % — Agent commission on this order, as a percentage of its value. [decimal(5,2) NULL] */
	commission_pct: number | null;
	/** Commission — What the sales partner earns as commission: each line's net value at the store's price times the percentage frozen onto the line. Empty without a sales partner. [decimal(20,4) NULL] */
	commission_total: number | null;
	/** Cost centre — The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it. [varchar(255) NULL] */
	cost_center: string | null;
	/** Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL] */
	created_at: string | null;
	/** Created by — The party that raised this record - an agent, or the customer themselves. [int unsigned NULL] */
	created_by_party_id: number | null;
	/** Currency code — ISO 4217 code the document's amounts are expressed in, frozen with the document - never relabelled when the store's currency is edited later. [char(3) NOT NULL] */
	currency: string;
	/** Currency — ID of the currency (see /currencies) every amount of the order is in. Fixed when the order is placed. [int unsigned NULL] */
	currency_id: number | null;
	/** Exchange rate — The currency's rate against the base currency when the order was made (amount = base amount x rate). Empty for an old order in another currency than the base one, whose rate was not recorded. [decimal(10,5) NULL] */
	currency_rate: number | null;
	/** Customer — The party this order is for. [int unsigned NULL; form-required; references party] */
	customer_party_id: number | null;
	/** Customer reference — The buyer's own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it. [varchar(255) NULL] */
	customer_reference: string | null;
	/** Customer not disclosed — True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner's own person, not the end customer. Set when the document is raised. [tinyint(1) NOT NULL; logical: boolean] */
	customer_undisclosed: string;
	/** Delivery method key — How the order goes to its customer, as the checkout decided it: `method-<id>` for one of the store's shipping methods, the key of an option from a store's own source, `custom` for a delivery staff wrote in their own words on the quote, or `later` for an order taken without a method, whose delivery cost the store tells the buyer before it ships (setting `checkout_delivery_none`). Null for an order without a delivery. Written with the order's delivery line (`lineKind` `delivery`), which holds the amounts; read-only in practice. [varchar(64) NULL] */
	delivery_key: string | null;
	/** Delivery method title — The title of the delivery method as the buyer saw it when the order was placed, in the order's language. It stays when the method is renamed or deleted later. Null for an order without a delivery line. [varchar(255) NULL] */
	delivery_title: string | null;
	/** Discount — The quote's own discount in percent, copied from the quote the order was made from; total_discount already includes it. [decimal(5,2) NULL] */
	discount_pct: number | null;
	/** Handed over at — When the order was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was. [datetime NULL] */
	handed_over_at: string | null;
	/** Handed over from — The party (a member of a buying company) whose order this was before a company administrator took them out of the company account. The order then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a order that was never handed over. [int unsigned NULL] */
	handed_over_from_party_id: number | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Import batch — Groups records that arrived in the same import run, so one run can be traced or reversed. [varchar(255) NULL] */
	import_batch_id: string | null;
	/** List total, gross — The list total with tax. [decimal(20,4) NULL] */
	list_total_gross: number | null;
	/** List total, net — The lines at their list prices - what the products calculated - before any discount. The order's totals are at the store's prices, which are the approver prices where one was set. [decimal(20,4) NULL] */
	list_total_net: number | null;
	/** List total, tax — The tax on the list total, at the lines' rates. [decimal(20,4) NULL] */
	list_total_tax: number | null;
	/** Order number — Human-readable reference shown to the customer. Assigned on creation and unique per store. [varchar(40) NOT NULL] */
	order_number: string;
	/** Originating quote — The quote this order was created from, when it came from one. [int unsigned NULL] */
	origin_quote_id: number | null;
	/** Overage share — The sales partner's share of what it charges its customer above the store's price. Zero while the partner has entered no customer prices. [decimal(20,4) NULL] */
	overage_total: number | null;
	/** Paid — Whether payment has been settled in full. Setting it to true marks the order paid by hand exactly as the order screen's "Mark paid" does: a settled payment record, a pending order moved on to confirmed, order.paid sent. [varchar(1) NOT NULL; logical: boolean] */
	paid: string;
	/** Paid on — When the order was settled. [datetime NULL] */
	paid_on: string | null;
	/** Partner's total to its customer, gross — What the sales partner charges its customer, with tax. Empty while the partner has entered no prices. [decimal(20,4) NULL] */
	partner_total_gross: number | null;
	/** Partner's net total to its customer — Net total at the prices the sales partner charges its own customer. Empty while the partner has entered none; the store's totals are never changed by it. [decimal(20,4) NULL] */
	partner_total_net: number | null;
	/** Partner's total to its customer, tax — The tax on what the sales partner charges its customer, at the lines' rates. Empty while the partner has entered no prices. [decimal(20,4) NULL] */
	partner_total_tax: number | null;
	/** Sales partner — ID of the sales partner (the company) that raised the order for a customer of its own. Empty when the buyer raised it for themselves. [int unsigned NULL; references company] */
	sales_partner_id: number | null;
	/** Shipped on — When the order left the store (UTC). The ship notice's shipment date; empty means "when the status became shipped". [datetime NULL] */
	shipped_at: string | null;
	/** Delivery address — Address used for delivery. A frozen reference. [int unsigned NULL; references address] */
	shipping_address_id: number | null;
	/** Source — Where this record came from: the storefront, an import, or someone creating it by hand. [varchar(16) NOT NULL; logical: enum] */
	source: string;
	/** Status — Where the document stands in its lifecycle. [varchar(16) NOT NULL; logical: enum] */
	status: string;
	/** VAT treatment — How the order is taxed, decided when it was made. `domestic`: delivered in the store's own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer's country). `exempt`: VAT-free by the country settings of a store outside the EU. `customer_exempt`: the customer holds a valid tax exemption certificate (no tax; the certificate is named in the document's `taxPlace`). Empty for documents made before the rules were recorded. [varchar(32) NULL; logical: enum] */
	tax_treatment: string | null;
	/** Discount total — Total reduction applied across the order. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_discount: number;
	/** Gross total — Net total plus tax total - what the customer pays. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_gross: number;
	/** Net total — Sum of the line totals before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_net: number;
	/** Tax total — Sum of the tax amounts across the lines. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL] */
	total_tax: number;
	/** Tracking number — The carrier's tracking number (128 characters). Goes into the ship notice as ShipmentIdentifier. [varchar(128) NULL] */
	tracking_number: string | null;
	/** Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL] */
	updated_at: string | null;
	/** VAT ID check record — The stored check (the name and address VIES has on record are kept there). Engine-owned. [int unsigned NULL] */
	vat_id_check_id: number | null;
	/** VIES consultation number — The consultation number (requestIdentifier) VIES gave for the check - the proof that it was made. Only a check that named the store's own VAT ID gets one; null otherwise. [varchar(64) NULL] */
	vat_id_check_ref: string | null;
	/** VAT ID check — What the VIES check of the buyer's VAT ID said when the order was taxed: `valid` (VIES confirmed the VAT ID), `invalid`, `unavailable` (VIES did not answer - VAT charged unless the store accepts and flags; checked again by the scheduled job), `bad_input` (not shaped as a VAT ID of its country), `unsupported` (no service checks IDs of that country), `unchecked`. Null when the order needed no check (no intra-Community exemption was in question). [varchar(16) NULL; logical: enum] */
	vat_id_check_status: string | null;
	/** VAT ID checked at — When the VIES check was made (UTC). [datetime NULL] */
	vat_id_checked_at: string | null;
	/** VAT ID not verified — True when the order would have been a VAT-free intra-Community supply but VIES did not confirm the VAT ID when it was made. VAT was charged - unless the store's policy is to accept and flag. Stays true after a later re-check confirms the ID: the order was made without the confirmation. [tinyint unsigned NOT NULL; logical: boolean] */
	vat_id_not_verified: string;
}

/** One #__cbx_sales_partner_product record, as Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel::getRecord() returns it. */
interface ConfigboxRecordSalesPartnerProduct {
	/** Commission — This partner's commission on this product, as a percentage. Empty = no override. [decimal(5,2) NULL] */
	commission_percent: number | null;
	/** Created at — When the record was created (UTC). [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Overage share — This partner's share of the overage on this product, as a percentage. Empty = no override. [decimal(5,2) NULL] */
	overage_percent: number | null;
	/** Product — The product these percentages are for. One row per partner and product. [int unsigned NULL; form-required; references product] */
	product_id: number | null;
	product_id_display_value: string | null;
	/** Sales partner — The sales partner these percentages are for. [int unsigned NULL; form-required; references company] */
	sales_partner_id: number | null;
	sales_partner_id_display_value: string | null;
	/** Updated at — When the record was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_sales_partner_territory record, as Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel::getRecord() returns it. */
interface ConfigboxRecordSalesPartnerTerritory {
	/** Country — The country of the territory, as an ISO 3166-1 alpha-2 code (AT, DE, US). [char(2) NOT NULL; form-required] */
	country_code: string;
	/** Created at — When the record was created (UTC). [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Region — The state or province, as an ISO 3166-2 code (AT-4, US-CA). Empty = the whole country. [varchar(12) NOT NULL] */
	region_code: string;
	/** Sales partner — The sales partner the territory is assigned to. [int unsigned NULL; form-required; references company] */
	sales_partner_id: number | null;
	sales_partner_id_display_value: string | null;
	/** Updated at — When the record was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
}

/** One #__cbx_salutations record, as Rovexo\CbxCore\Customer\Models\SalutationsModel::getRecord() returns it. */
interface ConfigboxRecordSalutation {
	/** Gender — Gender this salutation implies, used to select the right form of address in generated documents. [varchar(50) NOT NULL; logical: enum] */
	gender: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Salutation — The form of address as it appears in documents and forms. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_config record, as Rovexo\CbxCore\Store\Models\ConfigModel::getRecord() returns it. */
interface ConfigboxRecordSettings {
	/** Agentic Commerce Protocol — `1`: the ACP endpoints answer (/.well-known/acp.json, /cbx-api/acp/checkout_sessions, the product feed). `0` (default): they answer 404. Kept in the Commerce settings store. [derived, not a column of this table; logical: boolean; only where the host passes addresses under /cbx-api/ on] */
	acp_enabled: string;
	/** Active Languages — The languages you can enter your texts in. You can choose a language here and translate it before you switch it on in your website. [derived array of assigned ids, from the xref table; form-required; references Rovexo\CbxCore\Store\Models\LanguagesModel] */
	active_languages: string[];
	/** Loading method for requirejs — "Immediately" leads to earlier readiness of JS functionality. "At onload" safeguards against problems with anonymous define modules. [varchar(50) NOT NULL; logical: enum] */
	add_requirejs_onload: string | null;
	/** AI agents for company accounts — The same as `agent_access_personal`, for the members of an approved company account (a direct-customer company). Kept in the Commerce settings store (key `agent_access_company`). [derived, not a column of this table; form-required; logical: enum] */
	agent_access_company: string;
	/** AI agents for sales partners — The same as `agent_access_personal`, for the people of an approved sales partner. Kept in the Commerce settings store (key `agent_access_partners`). [derived, not a column of this table; form-required; logical: enum; applies when partners_enabled in [1]] */
	agent_access_partners: string;
	/** AI agents for personal accounts — What the decision whether an AI agent may act for a customer starts with, for customers who neither belong to an approved company account nor work for an approved sales partner: `everyone` (always allowed), `on_request` (not until a request is approved) or `none` (not allowed). The customer group (`agent_access`), the company or sales partner (`agent_access`) and the customer (`agent_use`) can each say otherwise; the most specific one that says something decides. Kept in the Commerce settings store (key `agent_access_personal`; before 3.8.95 `agent_access_mode` for everybody). [derived, not a column of this table; form-required; logical: enum] */
	agent_access_personal: string;
	/** Agent activity: days kept — How many days entries of the agent activity log are kept before the clean-up removes them. 0 keeps them for good. Default 90. [int unsigned NOT NULL] */
	agent_activity_retention_days: number | null;
	/** Allow browsing without a customer account — Lets an assistant that is not signed in as anybody look at your catalog - products and their structure, priced exactly as your default customer group is allowed to see them (Customer Groups decides that, including whether prices are shown at all). It is READ-ONLY and always will be: everyone browsing anonymously shares one account, so configuring or using a cart would let them see each other's work. Turn this off to require a signed-in customer for everything. [varchar(1) NOT NULL; logical: boolean] */
	agent_allow_anonymous: string | null;
	/** Agent payments — `1` (default): ACP and UCP offer the payment handlers derived from the published payment providers that charge delegated credentials, and completing a checkout with one charges it. `0`: only invoice is offered. Kept in the Commerce settings store. [derived, not a column of this table; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	agent_card_payments: string;
	/** Days a connection lasts — How long an assistant stays connected after the customer approves it. It renews quietly while in use, so this is really "how long an unused connection survives before the customer has to approve it again". The customer can always turn one off sooner from their account page. Must be at least 1; for one that effectively never lapses, use a large number such as 3650. [int unsigned NOT NULL] */
	agent_connection_days: number | null;
	/** Extra note on the consent screen — Shown to the customer on the screen where they approve an assistant, under the standard explanation of what it will be able to do. Leave empty for the standard text alone. This one is per language, because a customer reads it. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	agent_consent_note: string | null;
	agent_consent_note_de_DE: string;
	agent_consent_note_en_GB: string;
	/** Let customers connect their own AI assistant — Opens this store to a customer's own AI assistant, which can then browse your catalog, configure products through your rules and fill that customer's cart. Turning it off closes the door for everyone: existing connections stop working on their next call, and no new one can be granted. It does not affect the assistant on your own configurator pages, nor an AI assistant you connect to the back office. [varchar(1) NOT NULL; logical: boolean] */
	agent_enabled: string | null;
	/** Agent feedback before adding to the cart — Whether an AI agent has to say how configuring went before it adds a configuration to the cart or asks for a quote. `1` (default): the adding tools refuse a call without a `feedback` object (ease 1-5, foundWhatWasNeeded yes/partly/no, problems, missing, confidence 1-5). `0`: the argument is optional. [varchar(1) NOT NULL; logical: boolean] */
	agent_feedback_required: string | null;
	/** AI agents may place shop orders — Magento only. `1`: a quote an AI agent accepts becomes a Magento order by itself (at staff approval when agent orders are held), with `agent_host_payment_method` and `agent_host_shipping_method`; it needs both, and the customer a Magento account. `0` (default): the agent prepares a quote and the customer checks out in the shop. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; only where the host has the checkout (Magento)] */
	agent_host_orders: string;
	/** Payment method for agent orders — Magento only. The code of an enabled offline payment method (`purchaseorder`, `banktransfer`, `checkmo`, `cashondelivery`) used for orders AI agents place. The quote's customer reference becomes the purchase order number. Kept in the Commerce settings store. [derived, not a column of this table; only where the host has the checkout (Magento); applies when agent_host_orders in [1]] */
	agent_host_payment_method: string;
	/** Shipping method for agent orders — Magento only. The carrier_method code (e.g. `flatrate_flatrate`) used for orders AI agents place. Kept in the Commerce settings store. [derived, not a column of this table; only where the host has the checkout (Magento); applies when agent_host_orders in [1]] */
	agent_host_shipping_method: string;
	/** House rules for customers' assistants — Your own instructions, added to the briefing every connecting assistant receives - shop-specific facts, what to emphasise, what never to promise. One per line. Applies on top of the "Advice for AI assistants" you can set per product. Deliberately not per language: an assistant reads this, not a customer, and it applies your instructions whatever language it then speaks. Write "answer in the customer's language" here if that is what you want. A change reaches an assistant on its NEXT connection, not mid-conversation. [text NULL] */
	agent_house_rules: string | null;
	/** Invoice through agent commerce protocols — `companies` (default: company and sales partner accounts), `everyone`, or `nobody`. Kept in the Commerce settings store. [derived, not a column of this table; logical: enum; only where the host passes addresses under /cbx-api/ on] */
	agent_invoice_for: string;
	/** Agent journal — Whether sessions of AI agents are journalled next to the visitor conversations: per connection and day the counts, the feedback, the problems the agent reported and the refused or failed calls the agent activity log did not keep. `1` (default) or `0`. Turned off, the tool `cbx_shop_report_problem` is refused and nothing is collected. [varchar(1) NOT NULL; logical: boolean] */
	agent_journal_enabled: string | null;
	/** Trusted agent key directories — https URLs of JWK sets (Web Bot Auth key directories, UCP profiles), one per line; {keyid} is replaced with the key id for a store with one address per key. Only these are fetched. Kept in the Commerce settings store. [derived, not a column of this table; only where the host passes addresses under /cbx-api/ on; applies when agent_signatures in [require, verify]] */
	agent_key_directories: string;
	/** Agent activity: days the finest entries are kept — How many days the entries only the third recording choice writes (single configurator selections, previews, look-ups) are kept. 0 keeps them as long as the rest; never longer than the rest. Default 14. [int unsigned NOT NULL] */
	agent_log_detail_retention_days: number | null;
	/** Agent activity: what is recorded — Which actions of AI agents are written to the agent activity log: 1 = what binds somebody (orders, quotes, approvals, account requests, deletions), 2 = also what changes something (default: the cart, configurations started, addresses, back-office records), 3 = everything, also each configurator selection and every look-up (product details, information, lists, the cart). What the lists then SHOW is chosen by each reader in their "Show" menu. [tinyint unsigned NOT NULL; logical: enum] */
	agent_log_level: string | null;
	/** Assistants may use the customer's cart — With this off an assistant can still browse and configure, and tell the customer what a configuration costs, but adding to the cart and everything after it - quantities, copying a line, removing one, saving a cart - is withheld. The customer finishes in the shop themselves. [varchar(1) NOT NULL; logical: boolean] */
	agent_may_use_cart: string | null;
	/** Card network agent tokens — `1`: UCP offers a `<store>.network_token` handler when a published payment provider charges network tokens. `0` (default): not offered. Kept in the Commerce settings store. [derived, not a column of this table; logical: boolean; only where the checkout is the one of CBX (not in Magento); applies when agent_card_payments in [1]] */
	agent_network_tokens: string;
	/** Recipients of AI agent requests and waiting agent orders (before 3.8.150) — Since 3.8.150 the addresses of the accounts in the row `ai_agent` of `approval_recipients`, separated by line breaks; writing it sets the rows `ai_agent`, `agent_order` and `machine_access` (an address of no account is refused, 3.8.285). Empty: those of the row `default` are told. Kept for clients of before - use `approval_recipients`. [derived, not a column of this table] */
	agent_notify_emails: string;
	/** Orders placed by AI agents — What happens to an order an AI agent places: `auto` - it is accepted like any order; `hold` - it waits as a quote until staff approve it. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	agent_order_approval: string;
	/** Payment terms for agent commerce — `immediate`, `net_15`, `net_30` (default), `net_60` or `net_90`. Announced in ACP checkouts and as UCP payment terms; a longer term an agent asks for is refused. Kept in the Commerce settings store. [derived, not a column of this table; logical: enum; only where the host passes addresses under /cbx-api/ on] */
	agent_payment_terms: string;
	/** Who decides requests to use an AI agent — Who is told about a request to use an AI agent and decides it: `staff` (default) - the recipients in `agent_notify_emails`; `manager` - the regional sales manager of the account's company (falls back to `staff` where the company has none or the manager has no e-mail address). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	agent_request_approver: string;
	/** Agent signatures — `off` (default), `verify` (check signed requests, refuse bad ones, record the agent) or `require` (ACP and UCP checkouts need a valid RFC 9421 signature). Kept in the Commerce settings store. [derived, not a column of this table; logical: enum; only where the host passes addresses under /cbx-api/ on] */
	agent_signatures: string;
	/** Administrators may connect their own Claude app — Whether administrators may connect Claude Code or the Claude app to the back office. A connected app works as the administrator's account. Off stops every connected app until it is on again. [varchar(1) NOT NULL; logical: boolean] */
	ai_admin_apps_allowed: string | null;
	/** What the back-office assistant may do — Comma-separated permissions (`catalog:manage,orders:view`): the most the back-office assistant may do in each area. It never does more than the person it works for may do. An area that is missing is closed to it; `none` closes every area. [varchar(255) NOT NULL] */
	ai_admin_areas: string;
	/** The assistant may decide on requests and price quotes — Whether the back-office assistant may decide on account requests and orders of AI agents and set, release or refuse the prices of quotes, for people who may do that themselves. It asks for a yes before every decision. [varchar(1) NOT NULL; logical: boolean] */
	ai_admin_decisions: string | null;
	/** Enable the authoring assistant — Adds an assistant panel to every ConfigBox admin screen. Describe a product and it builds it - pages, questions, answers, rules and prices - showing each step and opening what it just changed. It writes to your live store immediately and there is no undo, so it is off until you switch it on. It also needs the key of the provider of its model, under AI providers. Only users who may manage ConfigBox can see or use it. [varchar(1) NOT NULL; logical: boolean] */
	ai_admin_enabled: string | null;
	/** Let the assistant move your screen — While the assistant works, your admin screen follows it to whatever it has just built or changed, so you watch the work happen in the real interface instead of reading about it. Each step is listed with a link either way, and the panel has its own switch for this that you can flip mid-conversation. [varchar(1) NOT NULL; logical: boolean] */
	ai_admin_follow_along: string | null;
	/** Maximum reply length — In tokens, roughly three quarters of a word each. It caps ONE step of the assistant's work, not the whole job - and a step is a short plan plus the records it writes, so this needs far more room than a chat reply. Too low and a step is cut off before it produces anything, which ends the work with nothing done. [decimal(20,4) NOT NULL] */
	ai_admin_max_tokens: number | null;
	/** Model — Building a product is long work with many steps in a row. Smaller models lose the thread of a twenty-step build more often; the setting is here for simple catalogs and for trying. [varchar(50) NOT NULL; logical: enum] */
	ai_admin_model: string | null;
	/** Safety copies to keep per product — Before the assistant changes a product that already exists, it exports the whole product to a package you can import back. One is kept per conversation turn that touches the product, and older ones are deleted once there are more than this. Packages you exported yourself from the Product Transfer screen are never touched. [decimal(20,4) NOT NULL] */
	ai_admin_snapshot_keep: number | null;
	/** Corner of the product advisor — The corner of the window in which the product advisor's button floats on the product list, the product page, the configurator and the cart, and from which its chat window opens: `bottom_right` (default), `bottom_left`, `top_right` or `top_left`. A visitor who moved the window to the other side keeps that side. [varchar(50) NOT NULL; logical: enum] */
	ai_advisor_corner: string | null;
	/** Enable the configurator advisor — Shows the advisor panel on configurator pages, where it helps the visitor configure the product they are on - and on the cart, so a conversation is not abandoned when a configuration is added. It also needs an API key below - without one the panel stays hidden. [varchar(1) NOT NULL; logical: boolean] */
	ai_advisor_enabled: string | null;
	/** Model for the journal analysis — Used for the per-conversation lessons and the Insights reports. These run rarely and their quality decides what the team works on, so a bigger model than the chat one usually pays off. [varchar(50) NOT NULL; logical: enum] */
	ai_analysis_model: string | null;
	/** Anthropic API key — The API key of the AI provider Anthropic, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_api_key: string | null;
	/** Ask for consent before the first message — When on, the chat advisor shows an "I agree" step before a visitor can send the first message; the server refuses messages sent without it. [varchar(1) NOT NULL; logical: boolean] */
	ai_ask_consent: string | null;
	/** Analyse finished conversations — Lets the scheduled task write the lessons-learned review (one API call per conversation). Turn off to analyse only on demand from the journal. [varchar(1) NOT NULL; logical: boolean] */
	ai_auto_analyze: string | null;
	/** Enable the product finder on product list and product pages — Shows the advisor panel on product list and product pages, where it helps the visitor work out WHICH product suits them and then takes them to its configurator or adds it to the cart. It knows your whole catalog, not just the products on the list being viewed. Uses the same key, model and persona as the setting above; needs an API key either way. [varchar(1) NOT NULL; logical: boolean] */
	ai_catalog_advisor_enabled: string | null;
	/** Contact e-mail (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_catalog_email: string | null;
	/** Contact name (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_catalog_name: string | null;
	/** Contact e-mail (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_developers_email: string | null;
	/** Contact name (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_developers_name: string | null;
	/** Contact e-mail (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_product_owner_email: string | null;
	/** Contact name (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_product_owner_name: string | null;
	/** Contact e-mail (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_team_email: string | null;
	/** Contact name (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_team_name: string | null;
	/** Contact e-mail (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_vendor_email: string | null;
	/** Contact name (before 3.8.290) — No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading. [varchar(255) NOT NULL] */
	ai_contact_vendor_name: string | null;
	/** Greeting — The first message in the panel, in each language you run. Leave empty for the built-in greeting, which is already translated. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	ai_greeting: string | null;
	ai_greeting_de_DE: string;
	ai_greeting_en_GB: string;
	/** House rules for the assistant — Your own instructions, added to the assistant's briefing - shop-specific facts, what to emphasise, what never to promise. One per line. [text NULL] */
	ai_house_rules: string | null;
	/** Keep the diagnostic journal — Records every conversation with its reasoning, actions and outcomes for the Chat Advisor journal. Turning it off blinds the journal and the lessons-learned analysis. [varchar(1) NOT NULL; logical: boolean] */
	ai_journal_enabled: string | null;
	/** Delete journalled conversations after (days) — The journal stores what visitors typed, so it should not be kept forever. Conversations older than this are deleted, with their turns and events, when the scheduled analysis runs. 0 keeps everything, which is the default so nothing is ever deleted without being asked for. [varchar(255) NOT NULL] */
	ai_journal_retention_days: string | null;
	/** Also write the journal to a log file — The journal lives in the database; this additionally mirrors each turn into custom_chatadvisor.log for grepping. Off by default. [varchar(1) NOT NULL; logical: boolean] */
	ai_journal_to_file: string | null;
	/** DeepSeek API key — The API key of the AI provider DeepSeek, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_deepseek: string | null;
	/** Google Gemini API key — The API key of the AI provider Google Gemini, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_google: string | null;
	/** MiniMax API key — The API key of the AI provider MiniMax, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_minimax: string | null;
	/** Mistral AI API key — The API key of the AI provider Mistral AI, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_mistral: string | null;
	/** Moonshot AI (Kimi) API key — The API key of the AI provider Moonshot AI (Kimi), used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_moonshot: string | null;
	/** OpenAI API key — The API key of the AI provider OpenAI, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_openai: string | null;
	/** Alibaba Cloud (Qwen) API key — The API key of the AI provider Alibaba Cloud (Qwen), used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_qwen: string | null;
	/** xAI API key — The API key of the AI provider xAI, used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	ai_key_xai: string | null;
	/** Assistant may add the configuration to the cart — With this off the assistant advises and selects, but the visitor completes the purchase themselves. [varchar(1) NOT NULL; logical: boolean] */
	ai_may_add_to_cart: string | null;
	/** Assistant may help in the checkout — When on, the chat advisor is also shown in the Commerce checkout and on the quote request page, where it fills in the form from what the visitor writes. It never accepts the terms or places an order. Conversations there are not journaled. [varchar(1) NOT NULL; logical: boolean] */
	ai_may_assist_checkout: string | null;
	/** Assistant may navigate the configurator — Lets the assistant switch configurator pages and scroll to a question - useful when a visitor asks to be shown something. [varchar(1) NOT NULL; logical: boolean] */
	ai_may_drive_page: string | null;
	/** Assistant may change the cart — Lets the assistant change a line item's quantity, remove it, copy it, or reopen it for editing when the visitor asks - the same things the buttons on the cart page do. It always asks before removing anything, and it can never touch a cart that has become an order. [varchar(1) NOT NULL; logical: boolean] */
	ai_may_edit_cart: string | null;
	/** Model — Smaller models are cheaper and faster; larger ones follow instructions more reliably and give better advice. [varchar(50) NOT NULL; logical: enum] */
	ai_model: string | null;
	/** Persona — How the assistant carries itself: a neutral advisor, a sales agent that moves towards the purchase, or a technical consultant. [varchar(50) NOT NULL; logical: enum] */
	ai_persona: string | null;
	/** Messages per visitor per hour — A lid on API spend. A visitor who reaches it is asked to wait a while. [decimal(20,4) NOT NULL] */
	ai_rate_limit_per_hour: number | null;
	/** Model for translations — The AI model that translates the catalogue when CBX does it itself. Empty is the recommended one. An agent that translates over MCP uses its own model. [varchar(50) NOT NULL; logical: enum] */
	ai_translation_model: string | null;
	/** Send vendor recommendations to the software vendor — After each analysis run, sends the recommendations addressed to the software vendor - feature proposals and capability gaps, including the visitor quotes that back them - to the endpoint below. Each send also names this site's address and its usage totals (orders, conversations, products), so the vendor can weigh a request against the size of the shop. This helps the vendor build what your visitors actually asked for. Off by default; nothing leaves this site until you turn it on. [varchar(1) NOT NULL; logical: boolean] */
	ai_vendor_relay: string | null;
	/** Vendor endpoint URL — Where the vendor recommendations are sent - an https:// address. Leave at the default unless the vendor tells you otherwise. [varchar(255) NOT NULL] */
	ai_vendor_relay_url: string | null;
	/** Include the visitor quotes — Sends the visitors' own words alongside each recommendation - what someone actually typed when they hit the gap, and the question that sums it up. Without them the vendor still gets the recommendation and the numbers behind it, but not the wording that makes the case. Turn this off if your privacy policy does not cover sharing customer wording with the software vendor; recommendations already sent are then sent again without it, which replaces the wording the vendor holds. [varchar(1) NOT NULL; logical: boolean] */
	ai_vendor_relay_verbatim: string | null;
	/** Show delivery address fields by default — Choose yes to show delivery address form by default, customers can select -same as billing- to hide it. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	alternate_shipping_preset: string;
	/** Answer prices — What the configurator shows as an answer's price. `full` (the default): its own price. `surcharge`: the difference to the answer chosen now ("+ € 370.00", "− € 330.00", "same price"; the chosen answer says "selected"). The overview, the price bar, the cart and all documents keep the full prices. Where a customer may not see prices, neither is shown. [varchar(16) NOT NULL; logical: enum] */
	answer_price_display: string;
	/** AP2 checkout mandates — `1`: UCP checkouts carry ap2.merchant_authorization and completing needs ap2.checkout_mandate (AP2 v0.2). `0` (default): no mandates. Kept in the Commerce settings store. [derived, not a column of this table; logical: boolean; only where the host passes addresses under /cbx-api/ on; applies when ucp_enabled in [1]] */
	ap2_enabled: string;
	/** Approval recipients — Who decides the store's approvals and is told about them, per kind: row => {users}. The row `default` stands for every kind that names nobody of its own (not for `price_release`). Users are platform user ids - any account of the site; being listed lets the account decide, and puts it into the website group for approvers (`website_group_store_approvers`). Groups and e-mail addresses are refused (since 3.8.285). Writing replaces the whole map. Kept in the Commerce settings store, not in the settings table. [derived, a shape the property declares - see the JSON schema] */
	approval_recipients: {  } | Array<unknown>;
	/** Show gross prices to B2B customers too — Whether customer groups in B2B mode see gross prices too (`1`) or net prices with the tax added on top (`0`, the default). B2C groups always see gross prices. Decides the displayed price everywhere, including `formatted` in the runtime API. [varchar(1) NOT NULL; logical: boolean; only where CBX has the currencies and taxes (not in Magento)] */
	b2b_show_gross: string;
	/** Materials list email status — The order status at which the shop manager notification carries the materials list as CSV attachments; 0 for never. [int NOT NULL] */
	bom_email_status: number;
	/** Materials push status — The order status at which the frozen materials list is pushed to every part source that can take orders; 0 for manual pushes only. [int NOT NULL] */
	bom_push_status: number;
	/** Who buys from the store — `consumers`, `businesses` or `both` - the answer to the setup assistant's "Who buys from you?". The legal and tax recommendations read it; the checkout shows the buyer-type choice only for `both`. Not the price display (net or gross), which the customer groups decide. [varchar(50) NOT NULL; logical: enum] */
	buyer_types: string;
	/** Delivery costs in the checkout — `included`: the checkout says delivery is included in the total; `extra`: it says delivery costs come on top and links to the delivery information. [varchar(50) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento); applies when checkout_delivery_methods in [0]] */
	checkout_delivery_costs: string;
	/** Delivery methods in the checkout — Whether the Commerce checkout offers the store's shipping methods for the delivery address and adds the chosen one to the order as a line of its own. Off (the default): the checkout says what `checkout_delivery_costs` says. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	checkout_delivery_methods: string;
	/** When no delivery method fits the address — With `checkout_delivery_methods` on, what the checkout does for a delivery address that no method covers: `quote` (the default) refuses the order and offers a quote request and the contact link; `later` takes the order without a delivery line - its `delivery_key` is `later` - and tells the buyer that the delivery cost follows before the goods are shipped. [varchar(16) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento); applies when checkout_delivery_methods in [1]] */
	checkout_delivery_none: string;
	/** Delivery method chosen at first — With `checkout_delivery_methods` on: `cheapest` chooses the cheapest method that is no pick-up, `first` the first in the store's order, `none` leaves the choice to the buyer, who must make it. [varchar(16) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento); applies when checkout_delivery_methods in [1]] */
	checkout_delivery_preselect: string;
	/** Invoices for Commerce orders — When a Commerce order gets its invoice: `paid` as soon as it is paid, `manual` only when the store issues it on the order, `off` never. Commerce invoices share the number series (prefix, start), the payment term and "send invoice via email" with the classic invoices. [varchar(50) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento)] */
	commerce_invoice_mode: string | null;
	/** Invoices for checkout orders — Whether Commerce orders get invoices (`commerce_invoice_mode` says when). `0`: no new invoices, `commerce_invoice_mode` is kept; existing invoices stay downloadable. Switching on while the mode is `off` sets it to `paid`. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	commerce_invoices_enabled: string;
	/** Company accounts for direct customers — How a customer who buys for themselves gets a company account: `open` lets any signed-in customer set one up at once, `request` makes them apply and wait for staff to approve the request in the Account requests queue. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when customers_enabled in [1]] */
	company_accounts_mode: string;
	/** Recipients of new company account requests (before 3.8.150) — Since 3.8.150 the addresses of the accounts in the row `direct_customer` of `approval_recipients`, separated by line breaks; writing it sets that row (an address of no account is refused, 3.8.285). Empty: those of the row `default` are told. Kept for clients of before - use `approval_recipients`. [derived, not a column of this table; applies when company_accounts_mode in [request] and customers_enabled in [1]] */
	company_request_notify_emails: string;
	/** Copy link button — Whether the configurator shows the button "Copy link", which copies a link that holds all selections and never expires. [varchar(1) NOT NULL; logical: boolean] */
	configuration_link_button: string;
	/** Selections in the address bar — Whether the configurator page keeps the current selections in the browser's address, after the #, so that the address opens the same configuration. [varchar(1) NOT NULL; logical: boolean] */
	configuration_link_in_url: string;
	/** Short link validity in days — How many days a new short link to a configuration works, 1 to 3650 (28 until it is set). Uploaded files that only a link names are kept for the same time. Existing links keep their date. [int NOT NULL; form-required] */
	configuration_short_link_days: number;
	/** Short link button — Whether customers and API clients can make short links to a configuration. Existing ones keep working until they expire. [varchar(1) NOT NULL; logical: boolean] */
	configuration_short_links: string;
	/** Configurator for signed-in customers only — Choose yes to let only signed-in customers use the configurator. A guest sees a note asking them to sign in instead of the configurator, and the configurator endpoints refuse a guest. Staff in the admin area are never affected. [varchar(1) NOT NULL; logical: boolean] */
	configurator_requires_login: string;
	/** Wait for cookie consent — When on, statistics (Google Analytics), external media and maps load only after the visitor granted the matching category through the configbox/consent module (window event cbx:consent). [varchar(1) NOT NULL; logical: boolean] */
	consent_required: string | null;
	/** Product List for continue shopping — Choose a product list to which customers go when they click continue shopping links. [int unsigned NULL; references product-list; only where CBX shows the products (not in Magento)] */
	continue_list_id: number | null;
	continue_list_id_display_value: string | null;
	/** Shop orders in the customer area — Where the host runs the checkout (Magento) only. `1` (default): the customer area's Orders tab lists the host's orders of the customer's account and of their colleagues in the same buying company. `0`: the tab opens the host's own page of the account's orders. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; only where the host has the checkout (Magento); applies when customers_enabled in [1]] */
	customer_area_shop_orders: string;
	/** Customer webhooks — Whether customers and sales partner people may register their own webhooks (AI agents tab, /cbx-api/v1/my/webhooks). `1` (default) or `0`. Needs the account to be allowed AI agents and API keys too. Off, their webhooks get no deliveries and none can be added. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean] */
	customer_webhooks: string;
	/** Customer webhooks per person — How many webhooks one customer or sales partner person may have, 1 to 50. Default 5. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; applies when customer_webhooks in [1]] */
	customer_webhooks_max: string;
	/** Direct customers enabled — Whether the store sells to direct customers - people and companies who buy for themselves, not through a sales partner (`1`) - or through its sales partners only (`0`). Switched off, company accounts are neither set up nor requested any more and the storefront stops offering to open a customer account; existing customers, their companies, quotes and orders stay as they are. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean] */
	customers_enabled: string;
	/** Customers may switch currency — Whether the storefront offers the currency switcher. Off, a signed-in customer sees their preferred currency (company first, then account) and everybody else the default currency. [varchar(1) NOT NULL; logical: boolean] */
	customers_may_switch_currency: string;
	/** Default Country — Choose the country a new customer should have, when automatic determination failed or is not available. [int unsigned NULL; references country; only where the checkout is the one of CBX (not in Magento)] */
	default_country_id: number | null;
	default_country_id_display_value: string | null;
	/** Default Customer Group — Choose the customer group a new customer should be put in. [int unsigned NULL; references customer-group; only where the checkout is the one of CBX (not in Magento)] */
	default_customer_group_id: number | null;
	default_customer_group_id_display_value: string | null;
	/** Default Product Image — The product image to be displayed in lists when no specific image is uploaded. [varchar(255) NOT NULL; only where CBX shows the products (not in Magento)] */
	defaultprodimage: string | null;
	defaultprodimage_href: string;
	defaultprodimage_path: string;
	/** Where the store delivers — Comma-separated: `home` (the store's own country - for Canada and the US its province or state), `region` (other EU countries for an EU store, other provinces or states), `world` (beyond). Empty while never answered. [varchar(255) NOT NULL] */
	delivery_areas: string;
	/** Length unit — The unit every size in the store is given in: mm, cm, m, in or ft. [varchar(16) NOT NULL; logical: enum] */
	dimensionunits: string;
	/** Disable Shipping — Choose yes to disable shipping functionality in the system. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	disable_delivery: string;
	/** Pack and ship orders in CBX — Whether the back office has the screen Dispatch (orders to ship, pick lists, packing slips, hand-over). Off for stores that ship with another program. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	dispatch_enabled: string;
	/** Text on the packing slip — The store's own text at the end of every packing slip, per language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where the checkout is the one of CBX (not in Magento); applies when dispatch_enabled in [1]] */
	dispatch_slip_text: string | null;
	dispatch_slip_text_de_DE: string;
	dispatch_slip_text_en_GB: string;
	/** Offer the e-invoice XML to customers — Whether the customer's order page offers the e-invoice XML next to the invoice PDF (`1`) or only the PDF (`0`). [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	einvoice_customer_download: string | null;
	/** E-invoice format — The structured invoice made with every invoice (EN 16931): `` none (PDF only), `facturx` (ZUGFeRD / Factur-X EN 16931, the XML inside the PDF/A-3), `xrechnung` (XRechnung 3.0, CII XML), `peppol` (Peppol BIS Billing 3.0, UBL XML), or the key of a format from the customization folder (einvoice_formats/<key>/). [varchar(50) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento)] */
	einvoice_format: string | null;
	/** E-invoices — Whether invoices get an e-invoice file (`einvoice_format` says which). Needs `commerce_invoices_enabled`. `0`: no XML is made, `einvoice_format` is kept; stored e-invoices stay downloadable. Switching on without a format sets `facturx`. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	einvoices_enabled: string;
	/** Enable IP Geolocation tracking — Whether a new visitor's city, postal code and country are preset from their IP address (through the service in `geolocation_type`), so taxes and delivery can be estimated before they enter an address. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	enable_geolocation: string;
	/** Enable Invoicing — Choose yes to offer invoices for download by the customer in the customer account page. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	enable_invoicing: string;
	/** Enable profiling for selection XHR calls — Choose yes to display various analytical information in the JSON response of configurator selection XHR calls. Do not leave it activated on production sites for performance and security reasons. [varchar(1) NOT NULL; logical: boolean] */
	enable_performance_tracking: string;
	/** Reviews for Products — Choose yes to to let customers review products. You can override this setting for selected products at the product edit screen. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	enable_reviews_products: string;
	/** VAT-free sales to businesses in other EU countries — Whether a delivery to a business in another EU member state is VAT-free (Article 138 Directive 2006/112/EC) when VIES confirms its VAT ID - for a store established in the EU. `0`: every EU business pays VAT like a consumer, no VIES check is made, the recheck job and the EC Sales List rest; stored checks stay on their documents. [varchar(1) NOT NULL; logical: boolean] */
	eu_b2b_exemption: string;
	/** Explicit agreement to refund policy — Choose yes to let the customer agree to the refund policy before placing an order. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	explicit_agreement_rp: string;
	/** Explicit agreement to terms — Choose yes to let the customer agree to the terms and conditions before placing an order. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	explicit_agreement_terms: string;
	/** Geolocation service settings — The settings of the geolocation services. Write-only: post them as `gsetting_<service>_<setting>` instead of this. [mediumtext NULL; only where the checkout is the one of CBX (not in Magento); sensitive - on this server-side record, but stripped from every API read] */
	geolocation_settings: string | null;
	/** Geolocation service — Which service locates a visitor by IP address: `maxmind_geoip2_db` (database file on the server), `maxmind_geoip2_web`, `ipinfo`, `ip2location`, `cloudflare` (the headers Cloudflare adds) or the key of a provider this store added in its customization folder. Its settings are written as fields `gsetting_<service>_<setting>`. [varchar(32) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	geolocation_type: string;
	/** Google Pay merchant ID — The merchant id announced in the UCP com.google.pay handler (merchant_info.merchant_id). Optional in test mode. Kept in the Commerce settings store. [derived, not a column of this table; only where the checkout is the one of CBX (not in Magento); applies when agent_card_payments in [1]] */
	google_pay_merchant_id: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Maintenance Intervals — Intervals to run the maintenance scripts. [varchar(255) NOT NULL; form-required] */
	intervals: string | null;
	/** Invitation validity in days — How many days the link of a newly sent invitation works, 1 to 90. Invitations already sent keep the expiry they were sent with. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required] */
	invitation_validity_days: number;
	/** Invoice Generation — Automatic means that the system generates the invoice and offers it as soon as the order has the status PAID. Automatic after Clearance means that the shop manager has to set clearance in the order details page for the order. After Manual Upload means that the shop manager uploads a PDF before the invoice is offered. [varchar(50) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento)] */
	invoice_generation: string;
	/** Invoice Number Prefix — A text that is prepended to the invoice number. [varchar(255) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	invoice_number_prefix: string;
	/** Invoice Number Start — The invoice number the system should start with. [decimal(20,4) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	invoice_number_start: number;
	/** Invoice payment term in days — Days between the invoice date and the due date printed on an invoice of an order that is not paid yet. `0` prints no due date: the invoice asks for payment on receipt. [decimal(20,4) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	invoice_payment_days: number;
	/** Label for custom answer field 1 — The name of the answer custom field 1 (`assignment_custom_1`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_assignment_custom_1: string | null;
	/** Label for custom answer field 2 — The name of the answer custom field 2 (`assignment_custom_2`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_assignment_custom_2: string | null;
	/** Label for custom answer field 3 — The name of the answer custom field 3 (`assignment_custom_3`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_assignment_custom_3: string | null;
	/** Label for custom answer field 4 — The name of the answer custom field 4 (`assignment_custom_4`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_assignment_custom_4: string | null;
	/** Label for custom global answer field 1 — The name of the global answer custom field 1 (`option_custom_1`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_1: string | null;
	/** Label for custom global answer field 2 — The name of the global answer custom field 2 (`option_custom_2`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_2: string | null;
	/** Label for custom global answer field 3 — The name of the global answer custom field 3 (`option_custom_3`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_3: string | null;
	/** Label for custom global answer field 4 — The name of the global answer custom field 4 (`option_custom_4`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_4: string | null;
	/** Label for custom global answer field 5 — The name of the global answer custom field 5 (`option_custom_5`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_5: string | null;
	/** Label for custom global answer field 6 — The name of the global answer custom field 6 (`option_custom_6`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_option_custom_6: string | null;
	/** Label for product custom field 1 — The name of the product custom field 1 (`product_custom_1`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_1: string | null;
	/** Label for product custom field 2 — The name of the product custom field 2 (`product_custom_2`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_2: string | null;
	/** Label for product custom field 3 — The name of the product custom field 3 (`product_custom_3`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_3: string | null;
	/** Label for product custom field 4 — The name of the product custom field 4 (`product_custom_4`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_4: string | null;
	/** Label for product custom field 5 — The name of the product custom field 5 (`product_custom_5`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_5: string | null;
	/** Label for product custom field 6 — The name of the product custom field 6 (`product_custom_6`) in the product form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_product_custom_6: string | null;
	/** Label for question custom field 1 — The name of the question custom field 1 (`question_custom_1`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_1: string | null;
	/** Label for question custom field 2 — The name of the question custom field 2 (`question_custom_2`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_2: string | null;
	/** Label for question custom field 3 — The name of the question custom field 3 (`question_custom_3`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_3: string | null;
	/** Label for question custom field 4 — The name of the question custom field 4 (`question_custom_4`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_4: string | null;
	/** Label for question custom field 5 — The name of the translatable question custom field 1 (`question_custom_translatable_1`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_translatable_1: string | null;
	/** Label for question custom field 6 — The name of the translatable question custom field 2 (`question_custom_translatable_2`) in the question form. Empty keeps the field under its generic name. [varchar(255) NOT NULL] */
	label_question_custom_translatable_2: string | null;
	/** Old Alias Lifetime — How long old aliases should be remembered. Recommended time is the interval of search engine indexings. If you are not sure, use 21 days. [varchar(255) NOT NULL; form-required] */
	labelexpiry: string | null;
	/** Default language — Language tag of the store's default language. A required text must be there in this language; the others may be empty, and the shop then shows this one. [varchar(5) NULL; references Rovexo\CbxCore\Store\Models\LanguagesModel] */
	language_tag: number | null;
	/** Acceptance of the terms at the checkout — Whether the Commerce checkout asks the customer to tick a box accepting the terms, the privacy notice and the withdrawal policy - checked again on the server when the order is placed. Every order records the acceptance either way, with the versions of the texts accepted. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	legal_acceptance_required: string;
	/** License Manager Satellites — Part of the licence check. Leave as shipped. [varchar(255) NOT NULL; form-required] */
	license_manager_satellites: string | null;
	/** Log file size limit (MB) — Size at which a log file is rotated. 0 never rotates by size. [decimal(20,4) NOT NULL] */
	log_max_size_mb: number | null;
	/** Log file retention (days) — Rotated log files older than this are removed by the daily clean-up. 0 keeps them. [decimal(20,4) NOT NULL] */
	log_retention_days: number | null;
	/** Sign-in page — Which page customers are sent to when they need to sign in: `configbox` is ConfigBox's own sign-in page (view user, layout login), which signs into the host platform too; `platform` is the host platform's own login page (Joomla com_users, WordPress wp-login, Magento customer login). Every login link, login redirect and LOGIN_REQUIRED answer follows it. A platform without a login page of its own always uses ConfigBox's. [varchar(50) NOT NULL; form-required; logical: enum; only where the host has a sign-in page of its own] */
	login_page: string;
	/** Made to specification by default — Whether a product counts as made to the customer's specification (no right of withdrawal, Art. 16(c) Directive 2011/83/EU) unless the product says otherwise (`made_to_spec` on the product). [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	made_to_spec_default: string;
	/** Regional sales managers may: commission — Whether a back-office user who is a regional sales manager may change a sales partner's own commission, on its record and per product (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_commission: string;
	/** Regional sales managers may: conditions — Whether a back-office user who is a regional sales manager may change a sales partner's customer group, quote pricing, whether it may place orders and whether it must name its customers (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_conditions: string;
	/** Regional sales managers may: invite — Whether a back-office user who is a regional sales manager may send, re-send and withdraw invitations into a sales partner's account (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_invite: string;
	/** Regional sales managers may: overage — Whether a back-office user who is a regional sales manager may change the share of the overage a sales partner keeps, on its record and per product (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_overage: string;
	/** Regional sales managers may: security reset — Whether a back-office user who is a regional sales manager may reset the second sign-in step (authenticator apps, backup codes, passkeys) of a sales partner's people; off by default (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_security_reset: string;
	/** Regional sales managers may: status — Whether a back-office user who is a regional sales manager may suspend a sales partner and set it active again (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_status: string;
	/** Regional sales managers may: territories — Whether a back-office user who is a regional sales manager may assign and remove a sales partner's territories (`1`) or only sees it (`0`). Applies to the manager's own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	manager_may_territories: string;
	/** MaxMind licence key — The licence key of the MaxMind account, for the MaxMind web service and the database download. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; only where the checkout is the one of CBX (not in Magento); sensitive - on this server-side record, but stripped from every API read] */
	maxmind_license_key: string;
	/** MaxMind account ID — The MaxMind account ID (formerly user ID), used with the licence key by the MaxMind web service and the database download. [varchar(255) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	maxmind_user_id: string | null;
	/** Order e-mails — The e-mails of Commerce orders, per kind (`customer_received`, `customer_paid`, `customer_shipped`, `customer_cancelled`, `store_new_order`, `store_paid`): `{"customer_received": {"enabled": "1", "texts": {"en-GB": {"subject": "...", "text": "..."}}}}`. `enabled` `0` switches a mail off; a kind never set is on. An empty subject or text sends the built-in one. Placeholders {order_number}, {name}, {customer}, {total} and {shop_name} are replaced on sending. Kept in the Commerce settings store, not in the settings table. [derived, a shape the property declares - see the JSON schema; only where the checkout is the one of CBX (not in Magento)] */
	order_mails: {  };
	/** Order retention (years) — Orders younger than this keep their personal data when a customer is anonymised (statutory retention of business records). [int NOT NULL] */
	order_retention_years: number | null;
	/** EU One-Stop Shop — Whether the One-Stop Shop rules apply (`oss_mode` says how). `0`: as with `oss_mode` off - the delivery country's rate as entered; `oss_mode` is kept for switching back on. Switching on while `oss_mode` is off sets it to `threshold`. [varchar(1) NOT NULL; logical: boolean] */
	oss_enabled: string;
	/** Keep EU consumer gross prices — Whether consumers in other EU states pay the same gross price as at home (net prices adjusted by (1 + home rate) / (1 + destination rate)); the store's margin changes by that factor. Only for prices entered net, and only where the destination country's rate is charged. [varchar(1) NOT NULL; logical: boolean] */
	oss_keep_gross: string;
	/** VAT on EU distance sales — Which VAT a sale to a consumer in another EU member state is charged. `registered`: the store is registered for the One-Stop Shop - the destination country's rate (from `oss_registered_since` on, when set). `threshold`: the store's own rate until its cross-border consumer sales pass EUR 10,000 in the current or previous calendar year, then the destination's. `off` (default): the rate entered for the delivery country, as before 3.8.406. The settings form shows registered/threshold as the Yes/No `oss_registered` once the store left `off`. [varchar(50) NOT NULL; logical: enum] */
	oss_mode: string;
	/** Registered for the One-Stop Shop — The settings form's Yes/No over `oss_mode`: true = `registered`, false = `threshold`. Writing false leaves a store on `off` as it is. [derived, not a column of this table; logical: boolean] */
	oss_registered: number;
	/** Registered for OSS since — The day (Y-m-d) the store's One-Stop Shop registration took effect, or null. Before that day a store with `oss_mode` registered is taxed like `threshold`. [date NULL; applies when oss_mode in [registered]] */
	oss_registered_since: string | null;
	/** Default configurator page layout — The configurator page layout of every product whose own `page_layout` is `{"preset":"default"}`: a preset by name, or `custom` with `desktop`, `tablet` and `phone` (see the product field). Empty means the `standard` preset - picture and overview left, questions right. [text NULL; only where CBX shows the products (not in Magento)] */
	page_layout: { preset: "standard" | "configurator-left" | "picture-top" | "one-column" | "no-picture" | "custom"; desktop?: { left?: number; blocks?: Array<{ block: "visualization" | "overview" | "configurator"; place: "top" | "left" | "right"; visible: boolean }> }; tablet?: { left?: number; blocks?: Array<{ block: "visualization" | "overview" | "configurator"; place: "top" | "left" | "right"; visible: boolean }> }; phone?: { blocks?: Array<{ block: "visualization" | "overview" | "configurator"; visible: boolean }> } };
	/** Block continuing if selections are missing — Choose yes to disable the next and finish button if there are required unselected questions on the configurator page. This setting can be overridden for each configuration page. [varchar(1) NOT NULL; logical: boolean] */
	page_nav_block_on_missing_selections: string;
	/** Show cart button only on last page — When you choose yes, the add-to-cart button shows only on the last page. Otherwise it will show on all pages. [varchar(1) NOT NULL; logical: boolean] */
	page_nav_cart_button_last_page_only: string;
	/** Show page navigation with next and previous buttons — Choose yes to show next and previous buttons below the page questions. [varchar(1) NOT NULL; logical: boolean] */
	page_nav_show_buttons: string;
	/** Show page navigation using tabs — Choose yes to show page tabs above the page questions. [varchar(1) NOT NULL; logical: boolean] */
	page_nav_show_tabs: string;
	/** Partner application fields — Which company data a sales partner application asks for: company field name => `required`, `optional` or `hidden`. A field left out follows its default, and the company name is always required. Kept in the Commerce settings store, not in the settings table. [derived, a shape the property declares - see the JSON schema; applies when partners_enabled in [1]] */
	partner_application_fields: {  } | Array<unknown>;
	/** Partner area product list — The id of the product list the partner area's "Configure a product" button leads to; 0 for none: the button then leads to the list `continue_list_id`, and is left out when that is empty, too. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; only where CBX shows the products (not in Magento); applies when partners_enabled in [1]] */
	partner_area_list_id: number;
	/** Approve colleagues invited by a supervisor — Whether somebody a sales partner's supervisor invited joins at once on accepting (`0`, default) or waits under Account requests for the store's approval (`1`). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_colleague_approval: string;
	/** Store-wide partner commission (percent) — The commission a sales partner earns on the net value of what it sells at the store's prices, in percent (0 to 100), unless the partner, the product or the pair of both carries a rate of its own. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; applies when partners_enabled in [1]] */
	partner_commission_percent: number;
	/** Partner customer disclosure — Whether a sales partner's quote or order has to name the customer it is for: `required` or `optional`. A partner company can override this on its own record. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when partners_enabled in [1]] */
	partner_customer_disclosure: string;
	/** What a sales partner's employees see — The store's default for what a sales partner's employees (not its supervisors) see: `own` (the quotes and orders they raised or bought themselves) or `all` (every document of the partner). Default `own`. A partner company overrides it with `employee_visibility`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when partners_enabled in [1]] */
	partner_employee_visibility: string;
	/** Sales partners may change prices for their customers — The store's word on whether sales partners may set what they charge their customers per quote line (`1`) or not (`0`). Default `1`. A customer group (`partner_line_prices` of the group) and a sales partner company (`partner_line_prices`) can say `allow` or `deny` instead; the most specific level that is not `inherit` decides. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_line_prices: string;
	/** Dealer locator contact form — Whether visitors can send a listed sales partner a message from the dealer locator (`1`, the default) or not (`0`). The message goes to every employee of the partner whose account is not suspended, else to the company e-mail. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partner_locator_enabled in [1] and partners_enabled in [1]] */
	partner_locator_contact: string;
	/** Dealer locator enabled — Whether the storefront dealer locator page exists (`1`) or answers 404 (`0`, the default). Needs sales partners switched on. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_locator_enabled: string;
	/** Dealer locator geocoding service — The service that turns addresses and postal codes into coordinates: `osm` (OpenStreetMap Nominatim, the default), `google` (the Google Geocoding API with `partner_locator_google_key`; falls back to OpenStreetMap when Google refuses) or `none` (coordinates are entered by hand; postal codes are matched against the partners' own). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when partner_locator_enabled in [1] and partners_enabled in [1]] */
	partner_locator_geocoder: string;
	/** Google Maps API key — The Google Maps API key the dealer locator loads Google Maps with, and the Google geocoder asks with. Not secret: it is part of the storefront page - restrict it to the site in the Google Cloud console. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; applies when partner_locator_enabled in [1] and partner_locator_map in [google] and partners_enabled in [1]] */
	partner_locator_google_key: string;
	/** Dealer locator map — Which map the dealer locator shows: `own` (the built-in SVG world map, the default) or `google` (Google Maps, which needs `partner_locator_google_key`; without a key the built-in map shows). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when partner_locator_enabled in [1] and partners_enabled in [1]] */
	partner_locator_map: string;
	/** Recipients of new partner account requests (before 3.8.150) — Since 3.8.150 the addresses of the accounts in the row `default` of `approval_recipients`, separated by line breaks; writing it sets that row - each address becomes the account with that address, an address of no account is refused (3.8.285). Kept for clients of before - use `approval_recipients`. [derived, not a column of this table; applies when partners_enabled in [1]] */
	partner_notify_emails: string;
	/** Store-wide partner share of the overage (percent) — The share a sales partner keeps of what it sells for above the store's price, in percent (0 to 100), unless the partner, the product or the pair of both carries a rate of its own. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; applies when partners_enabled in [1]] */
	partner_overage_percent: number;
	/** Deduct commission after a refund — Whether a refund of a sales partner's order books a deduction of the commission and the overage share of what was refunded (`1`) or the partner keeps them (`0`, default). Refunds recorded while it is off are not deducted later. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_refund_deduction: string;
	/** Sales territories enabled — Whether sales partners are assigned territories - countries, or single states and provinces (`1`) - or not (`0`). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_territories_enabled: string;
	/** Send the partner welcome e-mail on approval — Whether the welcome e-mail goes out by itself when a company is approved as a sales partner (`1`), or only when staff send it from the company record (`0`). Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; applies when partners_enabled in [1]] */
	partner_welcome_auto: string;
	/** Partner welcome e-mail texts — Subject and body of the sales partner welcome e-mail per active language: `{"en-GB": {"subject": "...", "body": "..."}}`. An empty subject or body sends the built-in text. Placeholders such as {company}, {contact_name}, {portal_url} and {shop_name} are replaced on sending. Kept in the Commerce settings store, not in the settings table. [derived, a shape the property declares - see the JSON schema; applies when partners_enabled in [1]] */
	partner_welcome_texts: {  };
	/** Sales partners enabled — Whether the store works with sales partners at all (`1`) or not (`0`). Switched off, nobody can apply, the partner screens and tools are withheld, and what is stored about partners is kept. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean] */
	partners_enabled: string;
	/** Public address for payment messages — The scheme, host and optional base path that replace the site's own in the webhook address ConfigBox hands to payment providers (and shows for registering at them), for a site that the providers cannot reach under its own address. An absolute http(s) URL without query or fragment, stored without a trailing slash, e.g. `https://pay.example.com` or `https://example.com/shop`. Empty (default): the site's own address. Return and cancel addresses are not changed. [varchar(255) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	payment_public_address: string;
	/** Peppol participant ID — The store's Peppol endpoint as `<scheme>:<identifier>` (e.g. `9930:DE123456789`), written as the seller's EndpointID of Peppol BIS invoices. Without it the seller's endpoint is its e-mail address of Store information (scheme EM). [varchar(255) NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	peppol_participant_id: string | null;
	/** Staff may have personal keys — Whether staff may make API keys that work with their own rights. Off stops every personal key until it is on again. [varchar(1) NOT NULL; logical: boolean] */
	personal_keys_allowed: string | null;
	/** Expand Configurator Pages — Whether the page groups in the overview of the recurring prices start opened. The store default; a product can decide otherwise. [varchar(50) NOT NULL; logical: enum] */
	pm_recurring_expand_categories: string;
	/** Show Configurator Pages — Whether the overview of the recurring prices groups its lines by configurator page. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_categories: string;
	/** Show overview — Whether the configurator page shows the price overview of the recurring prices at all. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_overview: string;
	/** Show Prices — Whether customers see the recurring prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_prices: string;
	/** Show question prices — Whether customers see what each question and answer adds to the recurring price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_questionprices: string;
	/** Show questions — Whether the overview of the recurring prices names the question of each selection. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_questions: string;
	/** Show taxes — Whether the overview of the recurring prices shows the tax lines. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_recurring_show_taxes: string;
	/** Expand Configurator Pages — Whether the page groups in the overview of the one-off (regular) prices start opened. The store default; a product can decide otherwise. [varchar(50) NOT NULL; logical: enum] */
	pm_regular_expand_categories: string;
	/** Show Configurator Pages — Whether the overview of the one-off (regular) prices groups its lines by configurator page. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_categories: string;
	/** Show overview — Whether the configurator page shows the price overview of the one-off (regular) prices at all. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_overview: string;
	/** Show Prices — Whether customers see the one-off (regular) prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure and the cart has no total; the product can then be quoted, not ordered. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_prices: string;
	/** Show question prices — Whether customers see what each question and answer adds to the one-off (regular) price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_questionprices: string;
	/** Show questions — Whether the overview of the one-off (regular) prices names the question of each selection. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_questions: string;
	/** Show taxes — Whether the overview of the one-off (regular) prices shows the tax lines. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_regular_show_taxes: string;
	/** Show delivery option — Whether the price overview on the configurator page shows the delivery (shipping) line. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	pm_show_delivery_options: string | null;
	/** Show net in B2C mode — Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean] */
	pm_show_net_in_b2c: string;
	/** Show payment option — Whether the price overview shows the payment line. The store default; a product can decide otherwise. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	pm_show_payment_options: string | null;
	/** Overview to show first — The order in which to show the 2 overviews. [varchar(50) NOT NULL; logical: enum] */
	pm_show_regular_first: string;
	/** Second amount in the price bar — Whether the price bar shows the gross amount beside a net price. The tax statement (net / incl. tax) and the delivery time are shown either way; with gross prices there is no second amount. [varchar(1) NOT NULL; logical: boolean] */
	pricebar_second_line: string;
	/** Price bar stays at the bottom of the screen — Whether the configurator's price bar is fixed to the bottom of the screen (true, the default) or stands in the page flow after the questions. [varchar(1) NOT NULL; logical: boolean] */
	pricebar_sticky: string;
	/** View selections link on phones — Whether the price bar shows the "View selections" link on phones. It is left out anyway where the page layout hides the overview on a phone. [varchar(1) NOT NULL; logical: boolean] */
	pricebar_summary_link: string;
	/** Privacy policy page — Which privacy policy is linked: `site` (the host site's own privacy page, where the platform names one - WordPress), `store` (the privacy notice of Store information, page privacypolicy) or `url` (privacy_policy_url). An empty choice falls back to the next one that exists; NULL means the site's page where there is one, else the store's text. [varchar(50) NULL; logical: enum] */
	privacy_policy_source: string | null;
	/** Privacy policy URL — Absolute URL of the store's own privacy policy, linked when privacy_policy_source is `url`. [varchar(255) NOT NULL; applies when privacy_policy_source in [url]] */
	privacy_policy_url: string | null;
	/** Licence key — The ConfigBox licence key of this store. Accepted on writes, never returned; empty on an update keeps the stored one. [varchar(255) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	product_key: string | null;
	/** Order of the category chips — The order of a product list's category chips. `name` (the default): alphabetical. `ordering`: the product lists' own order (the lists' `ordering` field). [varchar(16) NOT NULL; logical: enum; only where CBX shows the products (not in Magento)] */
	product_list_chip_order: string;
	/** Products per page in product lists — How many product cards a product list page shows at first, and how many each "Show more" adds (4 to 96). [int NOT NULL; form-required; only where CBX shows the products (not in Magento)] */
	product_list_page_size: number;
	/** Customers can sort by name — Whether the product lists offer "Name" as a sort choice. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	product_list_sort_name: string;
	/** Customers can sort by price — Whether the product lists offer "Price, low to high" as a sort choice. "Recommended" (the list's own order) is always offered; with no other choice the sort field is left out. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	product_list_sort_price: string;
	/** Purchase orders from purchasing systems become shop orders — Magento only. `1`: a cXML OrderRequest for a PunchOut cart becomes a Magento order, with `punchout_host_payment_method` and `punchout_host_shipping_method`; it needs both. `0` (default): an OrderRequest is answered 450. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean; only where the host has the checkout (Magento)] */
	punchout_host_orders: string;
	/** Payment method for purchase orders — Magento only. The code of an enabled offline payment method used for the orders purchasing systems send; with `purchaseorder` the order number of the purchasing system is the purchase order number. Kept in the Commerce settings store. [derived, not a column of this table; only where the host has the checkout (Magento); applies when punchout_host_orders in [1]] */
	punchout_host_payment_method: string;
	/** Shipping method for purchase orders — Magento only. The carrier_method code (e.g. `freeshipping_freeshipping`) used for the orders purchasing systems send. Its cost comes on top of the purchase order's total. Kept in the Commerce settings store. [derived, not a column of this table; only where the host has the checkout (Magento); applies when punchout_host_orders in [1]] */
	punchout_host_shipping_method: string;
	/** Approvers and staff may set their own line prices — Whether pricers, approvers and back-office users may set their own unit price on quote lines and a quote discount (`1`) or quotes always keep the calculated (list) prices (`0`). Default `1`. The list price is kept on each line either way. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; logical: boolean] */
	quote_own_line_prices: string;
	/** People who price quotes — Platform user ids of the accounts told about quotes that wait for prices (see `quote_pricers_mode`) - any account of the site; being listed lets the account price quotes and puts it into the website group for quote pricing. On Magento: admin users whose role opens CBX, no customers. Writing replaces the list. Kept in the Commerce settings store, not in the settings table. [derived, a shape the property declares - see the JSON schema] */
	quote_pricers: Array<number>;
	/** Who prices requested quotes — Who is told about a quote that waits for prices (manual pricing): `manager` = the regional sales manager of the quote's sales partner when they may price quotes, else (and for quotes without a sales partner) the accounts in `quote_pricers`; `accounts` = always the accounts in `quote_pricers`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	quote_pricers_mode: string;
	/** Quote pricing mode — How a new quote gets its prices: `auto` (automatic pricing) shows the calculated prices to the customer at once, `on_request` (manual pricing) withholds them until staff set and release them on the quote. A sales partner company can override this on its own record, a customer group with its `quote_pricing_mode`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	quote_pricing_mode: string;
	/** Quote validity in days — How many days a newly issued quote stays valid, 1 to 3650. Existing quotes keep the expiry date they were issued with. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required] */
	quote_validity_days: number;
	/** Recommendation recipients — Per audience (catalog, product-owner, developers, team), the accounts that get its recommendations: audience => {users: [platform user ids]}. Without a supervisor they see, take, work on and complete them and get a daily e-mail of new ones; with one they are who the supervisor hands them to. The software vendor's recommendations go to the Insights Hub relay, not to people. Writing replaces the whole map. Kept in the Commerce settings store. [derived, a shape the property declares - see the JSON schema] */
	recommendation_recipients: {  };
	/** Recommendations go through a supervisor — 1: new recommendations go to `recommendation_supervisor` only, who dismisses or assigns them (with a deadline) and completes what is ready for review. 0: each audience's accounts in `recommendation_recipients` get theirs directly. Needs a supervisor to take effect. [derived, not a column of this table; logical: boolean] */
	recommendation_supervised: string;
	/** Recommendation supervisor — The platform user id of the one account every new recommendation goes to while `recommendation_supervised` is 1. Any account of the site; 0 for nobody. [derived, a shape the property declares - see the JSON schema; applies when recommendation_supervised in [1]] */
	recommendation_supervisor: number | string;
	/** Vendor recommendation reviewer — While `ai_vendor_relay` is 0, the account that reviews, edits and sends the software vendor's recommendations by hand. 0: the supervisor (when `recommendation_supervised` is 1), else Super Users and holders of the permission to see all recommendations. [derived, a shape the property declares - see the JSON schema; applies when ai_vendor_relay not ['1']] */
	recommendation_vendor_reviewer: number | string;
	/** Review notification email address — The system sends a notification to this email address when a new review was created. [varchar(255) NOT NULL; only where CBX shows the products (not in Magento)] */
	review_notification_email: string;
	/** Selections shown before "Show all" — How many of a line's selections quote, order and cart pages show before a "Show all" button reveals the rest, 0 to 999 (6 until it is set); 0 shows every selection. Mails show the same number and name how many more there are; PDF documents always list every selection. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required] */
	selections_shown_limit: number;
	/** Send invoice via email — Choose yes to send the invoice to the customer via email. The email is sent as soon as the invoice is released. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	send_invoice: string;
	/** Show configuration codes to customers — Whether the cart, quote and order pages, quote, order and invoice PDFs and the order overview in e-mails show each line's configuration code (`1`) or not (`0`). The product's `configuration_code_generator` says how the code is made; lines of products without one have none either way. [varchar(1) NOT NULL; logical: boolean] */
	show_configuration_code: string;
	/** Display conversion table — Choose yes to display a currency conversion table below the currency module. [varchar(1) NOT NULL; logical: boolean; only where CBX has the currencies and taxes (not in Magento)] */
	show_conversion_table: string;
	/** Show recurring customer login — Choose yes to show a login form in forms for quotation requests and save order forms. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	show_recurring_login_cart: string;
	/** Wrong passwords that lock an account — How many wrong passwords within signin_lockout_window_minutes lock an account (or an e-mail address without one) for signin_lockout_minutes; the right password is refused while locked, a password reset ends the lock. 0 switches the lock off. 0 to 1000, default 10. Counted per account, beside the per-address rate limit rate_limit_signin. Stored as the system variable signin_lockout_attempts. [derived, not a column of this table; form-required; only where the host has accounts] */
	signin_lockout_attempts: number;
	/** Minutes an account stays locked — How long an account locked after wrong passwords refuses every password, the right one included. Passkey sign-in is not affected. 1 to 1440, default 15. Stored as the system variable signin_lockout_minutes. [derived, not a column of this table; form-required; only where the host has accounts] */
	signin_lockout_minutes: number;
	/** Minutes in which wrong passwords are counted — The wrong passwords counted toward signin_lockout_attempts must come within this many minutes; an older one starts the count over, and a right password resets it. 1 to 1440, default 15. Stored as the system variable signin_lockout_window_minutes. [derived, not a column of this table; form-required; only where the host has accounts] */
	signin_lockout_window_minutes: number;
	/** Second sign-in step: company — Whether a second sign-in step (authenticator app or passkey) is `optional` (offered under Account security), `recommended` (suggested after signing in, can be dismissed) or `required` (must be set up before anything else) for this kind of account. Members of a direct customer's company account. Default `optional`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	signin_second_step_company: string;
	/** Second sign-in step: partner — Whether a second sign-in step (authenticator app or passkey) is `optional` (offered under Account security), `recommended` (suggested after signing in, can be dismissed) or `required` (must be set up before anything else) for this kind of account. People of a sales partner. Default `optional`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum; applies when partners_enabled in [1]] */
	signin_second_step_partner: string;
	/** Second sign-in step: personal — Whether a second sign-in step (authenticator app or passkey) is `optional` (offered under Account security), `recommended` (suggested after signing in, can be dismissed) or `required` (must be set up before anything else) for this kind of account. Every other customer account. Default `optional`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	signin_second_step_personal: string;
	/** Second sign-in step: staff — Whether a second sign-in step (authenticator app or passkey) is `optional` (offered under Account security), `recommended` (suggested after signing in, can be dismissed) or `required` (must be set up before anything else) for this kind of account. People who work for the store, signing in to the back office or on the website. Default `recommended`. Kept in the Commerce settings store, not in the settings table. [derived, not a column of this table; form-required; logical: enum] */
	signin_second_step_staff: string;
	/** Shop address — What the links in e-mails sent by scheduled jobs start with, on Joomla, whose command line does not know the site's address. An absolute http(s) URL without login, query or fragment, stored without a trailing slash, e.g. `https://www.example.com` or `https://www.example.com/shop`. Empty (default): the address of the last visit where it belongs to the domain of the website in Store information, else that website. `--live-site`, `live_site` in configuration.php and the environment's `HTTP_HOST` come before it. [varchar(255) NOT NULL; only where the host does not know the shop's address by itself (Joomla)] */
	site_address: string;
	/** Show SKU in checkout record — Choose yes to show the product SKU and SKUs of selected options in the checkout page, order overview in notification emails and the shop manager order overview. [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	sku_in_order_record: string;
	/** Staff activity log — Whether back-office access to customer records is logged (the staff activity log: who looked at or changed which record, and when). [varchar(1) NOT NULL; logical: boolean] */
	staff_audit_enabled: string | null;
	/** Staff activity retention (days) — Staff activity entries older than this are removed by the daily clean-up. 0 keeps them. [int NOT NULL] */
	staff_audit_retention_days: number | null;
	/** Colour scheme of the storefront — The colour scheme of the storefront pages (configurator, product list, product page, cart, checkout, order page). `host` follows the website's `data-bs-theme` and is light without one; `light` and `dark` win over the website; `device` follows the visitor's system setting unless the website sets `data-bs-theme`. [varchar(50) NOT NULL; logical: enum] */
	storefront_color_scheme: string;
	/** Show Structured Data on Shop-Pages — Structured Data helps search engines to understand your products better and can improve your ranking and presentation in search engine results. [varchar(1) NOT NULL; logical: boolean; only where CBX shows the products (not in Magento)] */
	structureddata: string;
	/** Where should the system show product structured data — According to best practices, each product's structured data should be shown on one central page. This is to give clarity what the most relevant URL for each product is. Choose here to either show the structured data on configurator pages or product detail pages. [varchar(50) NOT NULL; logical: enum; only where CBX shows the products (not in Magento); applies when structureddata in [1]] */
	structureddata_in: string;
	/** Tax-exempt customers — Whether customers' and customer groups' tax exemptions (entity tax-exemption) apply. `0`: tax is charged to everybody, the exemptions are kept, their screen and fields are hidden. [varchar(1) NOT NULL; logical: boolean] */
	tax_exemptions_enabled: string;
	/** Default time zone — IANA time zone name (e.g. `Europe/Vienna`) times are shown in when nothing about the reader decides it, and for e-mails to the store. Empty: the website's own zone. Stored times are always UTC. [varchar(64) NULL; logical: enum] */
	timezone_default: string | null;
	/** GA4 API secret — Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one. [varchar(255) NOT NULL; applies when tracking_destination in [ga4] and tracking_enabled in [1] and tracking_ga4_sender in [server]; sensitive - on this server-side record, but stripped from every API read] */
	tracking_api_secret: string | null;
	/** Set consent default — Whether ConfigBox sends the consent mode default (all denied) before Tag Manager loads. [varchar(1) NOT NULL; logical: boolean; applies when tracking_enabled in [1] and tracking_gtm_load in [1]] */
	tracking_consent_default: string | null;
	/** Data layer name — The JavaScript variable events are pushed to, `dataLayer` by default. [varchar(255) NOT NULL; applies when tracking_enabled in [1]] */
	tracking_data_layer: string | null;
	/** Server destination — `ga4`, `server_gtm` or a store's own destination. [varchar(50) NOT NULL; logical: enum; applies when tracking_enabled in [1] and tracking_ga4_sender in [server]] */
	tracking_destination: string | null;
	/** Conversion tracking — Whether the storefront pushes events into the dataLayer and records them. [varchar(1) NOT NULL; logical: boolean] */
	tracking_enabled: string | null;
	/** GA4 region — `global` or `eu` collection endpoint. [varchar(50) NOT NULL; logical: enum; applies when tracking_destination in [ga4] and tracking_enabled in [1] and tracking_ga4_sender in [server]] */
	tracking_ga4_region: string | null;
	/** GA4 sender — `browser` or `server`. Never both: Google would count twice. [varchar(50) NOT NULL; logical: enum; applies when tracking_enabled in [1]] */
	tracking_ga4_sender: string | null;
	/** GTM container ID — Google Tag Manager web container, `GTM-...`. [varchar(255) NOT NULL; applies when tracking_enabled in [1]] */
	tracking_gtm_container_id: string | null;
	/** Load GTM — `1`: ConfigBox adds the Tag Manager base code itself. `0`: the website has it already and nothing is loaded. [varchar(50) NOT NULL; logical: enum; applies when tracking_enabled in [1]] */
	tracking_gtm_load: string | null;
	/** Event retention (days) — Events older than this are removed by the clean-up. 0 keeps them. [int NOT NULL; applies when tracking_enabled in [1]] */
	tracking_log_days: number | null;
	/** Event record — Whether events stay in the store's own table. [varchar(1) NOT NULL; logical: boolean; applies when tracking_enabled in [1]] */
	tracking_log_enabled: string | null;
	/** GA4 Measurement ID — The GA4 web stream, `G-...`. [varchar(255) NOT NULL; applies when tracking_enabled in [1]] */
	tracking_measurement_id: string | null;
	/** Offline purchases — When an order without online payment becomes a `purchase` event: `placed` or `paid`. [varchar(50) NOT NULL; logical: enum; applies when tracking_enabled in [1]] */
	tracking_offline_purchase: string | null;
	/** Server container URL — Full https address of the server-side GTM container's Measurement Protocol client. [varchar(255) NOT NULL; applies when tracking_destination in [server_gtm] and tracking_enabled in [1] and tracking_ga4_sender in [server]] */
	tracking_server_url: string | null;
	/** Trusted proxies — IP addresses or CIDR ranges of reverse proxies whose X-Forwarded-For header is believed. Empty: REMOTE_ADDR only. [text NULL] */
	trusted_proxies: string | null;
	/** Universal Commerce Protocol — `1`: the UCP endpoints answer (/.well-known/ucp, /cbx-api/ucp/checkout-sessions, /cbx-api/ucp/orders). `0` (default): they answer 404. Kept in the Commerce settings store. [derived, not a column of this table; logical: boolean; only where the host passes addresses under /cbx-api/ on] */
	ucp_enabled: string;
	/** Unordered Orders Lifetime — Time for unordered orders before deletion. [varchar(255) NOT NULL; form-required] */
	unorderedtime: string | null;
	/** URL Segment for Cart Page — Enter how the URL to your cart page should be like. Use only characters that can be in a URL. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where the host keeps a page for each product and list (WordPress)] */
	url_segment_cart: string | null;
	url_segment_cart_de_DE: string;
	url_segment_cart_en_GB: string;
	/** URL Segment for Account Page — Enter how the URL to your account page should be like. Use only characters that can be in a URL. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where the host keeps a page for each product and list (WordPress)] */
	url_segment_user: string | null;
	url_segment_user_de_DE: string;
	url_segment_user_en_GB: string;
	/** Use assets cache buster query string — Be sure to keep this enabled on production systems. Sole purpose of this setting is JavaScript debugging with disabled browser cache. [varchar(1) NOT NULL; logical: boolean] */
	use_assets_cache_buster: string;
	/** Show internal answer names in backend. — Whether the admin lists and the calculation editors show answers by their internal name instead of their title. [varchar(1) NOT NULL; logical: boolean] */
	use_internal_answer_names: string;
	/** Show internal question names in backend. — Choose yes to show the internal question names in backend listings. Useful if you use duplicate question titles. [varchar(1) NOT NULL; logical: boolean] */
	use_internal_question_names: string;
	/** Use minified CBX Stylesheet files — Whether the storefront loads the minified stylesheets. Turn off only to debug styles. [varchar(1) NOT NULL; logical: boolean] */
	use_minified_css: string;
	/** Use minified CBX Javascript files — Whether the storefront loads the minified scripts. Turn off only to debug scripts. [varchar(1) NOT NULL; logical: boolean] */
	use_minified_js: string;
	/** User Lifetime — Time for unregistered users without orders before deletion. [varchar(255) NOT NULL; form-required] */
	usertime: string | null;
	/** Days a VAT ID confirmation is used — How many days a valid VIES answer for a VAT ID is used again before the ID is checked anew (also when a quote or an order is placed). 1-365; `0` or empty means 30. [decimal(20,4) NOT NULL] */
	vat_id_check_days: number;
	/** Policy for VAT IDs that cannot be verified — What happens to a delivery that would be VAT-free (intra-Community supply) when VIES gives no answer for the buyer's VAT ID. `charge` (default): VAT is charged and the document is flagged as not verified. `accept`: no VAT, the document is flagged. An ID VIES reports invalid is always charged VAT. [varchar(50) NOT NULL; logical: enum] */
	vat_id_unverified_policy: string;
	/** Visualization renderer — What makes the image of products with the visualization type `generated` that have no renderer of their own: `endpoint` posts the selections to a web address and shows what comes back; any other value is the key of a renderer this store added in its customization folder. A renderer's settings are written as fields `vsetting_<renderer>_<setting>`, for `endpoint`: `vsetting_endpoint_url`, `vsetting_endpoint_secret`, `vsetting_endpoint_authorization` and `vsetting_endpoint_timeout`. [varchar(64) NOT NULL] */
	visualization_renderer: string;
	/** Visualization settings — The settings of the chosen renderer. Write-only: post them as `vsetting_<renderer>_<setting>` instead of this. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read] */
	visualization_settings: string | null;
	/** Offer the configurator page to the assistant in the visitor's browser (experimental) — Whether the configurator page registers its tools with the browser (WebMCP, an experiment of the browsers' makers), so that the assistant in the visitor's browser can read the configuration, choose answers and add to the cart. `0` by default. Needs the add-on `ai`; does not depend on `agent_enabled`. The cart tool also needs `agent_may_use_cart`. [varchar(1) NOT NULL; logical: boolean] */
	webmcp_enabled: string | null;
	/** Trial tokens for WebMCP — The store's own origin trial tokens for WebMCP, one per line. The configurator page shows them to the browser. Public by nature: they are bound to the store's domain. [text NULL; applies when webmcp_enabled in [1]] */
	webmcp_trial_tokens: string | null;
	/** Website group for company approvers — The platform group company approvers and administrators are added to, on account creation and sign-in; the Approvals menu item's access level includes it. Empty: none. Stored as the system variable setup_platform_group_approvers. [derived, not a column of this table; only where CBX puts accounts into groups of the website (Joomla, WordPress)] */
	website_group_approvers: string;
	/** Website group for direct customers — The platform group direct customers are added to, on account creation and sign-in. Empty: none. Not a ConfigBox customer group. Stored as the system variable setup_platform_group_customers. [derived, not a column of this table; only where CBX puts accounts into groups of the website (Joomla, WordPress)] */
	website_group_customers: string;
	/** Website group for sales partners — The platform group (Joomla user group, WordPress role) the people of approved sales partners are added to, on account creation and sign-in. Empty: none. Not a ConfigBox customer group. Stored as the system variable setup_platform_group_partners. [derived, not a column of this table; only where CBX puts accounts into groups of the website (Joomla, WordPress); applies when partners_enabled in [1]] */
	website_group_partners: string;
	/** Website group for quote pricing — The platform group (Joomla user group, WordPress role) the accounts in `quote_pricers` are added to - only for showing them the pricing menu item; being listed is what lets them price. The access level "Quote pricing" includes it. Empty: none. Stored as the system variable setup_platform_group_pricers. [derived, not a column of this table; only where CBX puts accounts into groups of the website (Joomla, WordPress)] */
	website_group_pricers: string;
	/** Website group for approvers — The platform group (Joomla user group, WordPress role) the accounts listed in `approval_recipients` are added to - only for showing them the Approvals menu item; being listed is what lets them decide. The access level "Approvers" includes it. Empty: none. Stored as the system variable setup_platform_group_store_approvers. [derived, not a column of this table; only where CBX puts accounts into groups of the website (Joomla, WordPress)] */
	website_group_store_approvers: string;
	/** Weight Unit — The unit every weight in the store is given in, e.g. kg or lb - product and answer weights, and the weights shipping rates are matched against. [varchar(255) NOT NULL] */
	weightunits: string | null;
	/** Days for delivery — For goods (`withdrawal_period_start` = `delivery`): the days added to the day an order was marked as shipped before the withdrawal period starts - the store's estimate of the way to the customer, 0 to 365 (7 by default). The law starts the period when the customer actually receives the goods and sets no number of days for delivery; choose enough for the slowest delivery. The event `onConfigboxWithdrawalDeliveryDays` can decide it per order. [smallint unsigned NOT NULL; form-required; only where the checkout is the one of CBX (not in Magento); applies when withdrawal_period_start in [delivery]] */
	withdrawal_delivery_days: number;
	/** Withdrawal button — Whether the customer area offers consumers a "Withdraw from contract" button on their Commerce orders during the withdrawal period (EU Directive 2023/2673). [varchar(1) NOT NULL; logical: boolean; only where the checkout is the one of CBX (not in Magento)] */
	withdrawal_enabled: string;
	/** Withdrawal period — The withdrawal period in days (14 by default). [smallint unsigned NOT NULL; only where the checkout is the one of CBX (not in Magento)] */
	withdrawal_period_days: number;
	/** Start of the withdrawal period — `delivery` (for goods - the law starts the period when the customer receives them): counted from the day the order was marked as shipped plus `withdrawal_delivery_days` (before it the period has not started); `order` (for services and digital content): from the day it was placed. [varchar(50) NOT NULL; logical: enum; only where the checkout is the one of CBX (not in Magento)] */
	withdrawal_period_start: string;
}

/** One #__cbx_shippers record, as Rovexo\CbxCore\Sales\Models\ShippersModel::getRecord() returns it. */
interface ConfigboxRecordShipper {
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Name — The carrier's name, shown to customers with the delivery options. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
}

/** One #__cbx_shipping_methods record, as Rovexo\CbxCore\Sales\Models\ShippingMethodsModel::getRecord() returns it. */
interface ConfigboxRecordShippingMethod {
	/** Note for the buyer — One short line shown under the method's name in the Commerce checkout, per language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	buyer_note: string | null;
	buyer_note_de_DE: string;
	buyer_note_en_GB: string;
	/** Delivery time — Lead time shown to customers, as free text. Display only. [int unsigned NULL] */
	deliverytime: number | null;
	/** External id — Identifier used by a fulfilment system for this option. [varchar(100) NOT NULL] */
	external_id: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Pick-up — Whether the buyer collects the order instead of having it delivered. A pick-up is never preselected in the checkout and is taxed for the store's country. [varchar(1) NOT NULL; logical: boolean] */
	is_pickup: string;
	/** Maximum weight — Heaviest configuration this option is offered for. [decimal(20,4) unsigned NOT NULL; form-required] */
	maxweight: number;
	/** Minimum weight — Lightest configuration this option is offered for. [decimal(20,4) unsigned NOT NULL; form-required] */
	minweight: number;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Pick-up address — Where the buyer collects the order, in one line: name of the place, street, postal code, city, country. [varchar(500) NULL; applies when is_pickup in [1]] */
	pickup_address: string | null;
	/** Opening note — When and how the order can be collected at the pick-up address, per language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when is_pickup in [1]] */
	pickup_note: string | null;
	pickup_note_de_DE: string;
	pickup_note_en_GB: string;
	/** Price — Charge for this option, before tax. [decimal(20,4) NOT NULL] */
	price: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Carrier — The carrier providing this option. [int unsigned NOT NULL; form-required; references shipper] */
	shipper_id: number;
	shipper_id_display_value: string | null;
	shipper_title: string | null;
	/** Tax class — Tax class applied to the delivery charge. [int unsigned NULL; references tax-class] */
	taxclass_id: number | null;
	taxclass_id_display_value: string | null;
	/** Name — The delivery option as customers read it at checkout. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	title: string;
	title_de_DE: string;
	title_en_GB: string;
	/** Zone — Geographic zone this option is offered in. Others do not see it. [int unsigned NOT NULL; form-required; references zone] */
	zone_id: number;
	zone_id_display_value: string | null;
	zone_label: string | null;
}

/** One #__cbx_staff_audit record, as Rovexo\CbxCore\Store\Models\StaffAuditModel::getRecord() returns it. */
interface ConfigboxRecordStaffActivity {
	/** Action — `view` (opened), `edit` (saved), `delete`, `download` (a document), `export` (all data downloaded), `anonymise`, or a store's own word. [varchar(24) NOT NULL; logical: enum] */
	action: string;
	/** Created at — When it happened (UTC). [datetime NULL] */
	created_at: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Note — A word on what happened, e.g. the number of the data protection request. Never customer data. [varchar(500) NULL] */
	note: string | null;
	/** Staff name — The name of the back-office user at the time, or empty for the command line and the website's own privacy tool. [varchar(190) NULL] */
	staff_name: string | null;
	/** Staff user id — The website account id of the back-office user. [int unsigned NULL] */
	staff_user_id: string | null;
	/** Subject id — The id of the record. The log names records by id only, so it holds no customer data itself. [int unsigned NULL] */
	subject_id: number | null;
	/** Subject type — What kind of record: `customer`, `party`, `company`, `order`, `salesorder`, `quote` or a store's own. [varchar(24) NOT NULL; logical: enum] */
	subject_type: string;
	/** Surface — `backoffice`, `joomla-privacy` (the website's privacy tool), `cli` or a store's own. [varchar(24) NULL; logical: enum] */
	surface: string | null;
}

/** One #__cbx_states record, as Rovexo\CbxCore\Store\Models\StatesModel::getRecord() returns it. */
interface ConfigboxRecordState {
	/** Country — The country this subdivision belongs to. [int unsigned NULL; form-required; references country] */
	country_id: number | null;
	country_id_display_value: string | null;
	country_name: string | null;
	/** Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_1: string | null;
	/** Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_2: string | null;
	/** Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_3: string | null;
	/** Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL] */
	custom_4: string | null;
	/** FIPS code — Two-digit FIPS code of a US state or Canadian province: a visitor's state is preselected with it when visitor geolocation is on. Empty for all other countries. [varchar(5) NOT NULL] */
	fips_number: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** ISO code — ISO 3166-2 subdivision code, e.g. `US-CA`. [varchar(50) NOT NULL] */
	iso_code: string;
	/** Name — The state or province name as shown to customers. [varchar(255) NOT NULL; form-required] */
	name: string;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	tax2_compound_tcr_1: string | null;
	tax2_name_tcr_1: string | null;
	tax2_rate_tcr_1: string | null;
	tax_code_tcr_1: string | null;
	tax_name_tcr_1: string | null;
	tax_rate_tcr_1: string | null;
	/** Time zone — IANA time zone name for customers whose address is in this state, unless they chose their own. Empty: the country's zone. Filled in for the states of countries with several zones (US, CA, AU, BR, MX, RU) when installed. [varchar(64) NULL; logical: enum] */
	timezone: string | null;
}

/** One #__cbx_shopdata record, as Rovexo\CbxCore\Store\Models\ShopDataModel::getRecord() returns it. */
interface ConfigboxRecordStore {
	/** Accessibility statement — The store's accessibility statement, per language - its own page in the shop (view accessibilitystatement). Required of many shops selling to consumers in the EU (European Accessibility Act). [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	accessibilitystatement: string | null;
	accessibilitystatement_de_DE: string;
	accessibilitystatement_en_GB: string;
	/** Country — Select the country from where sales in this store are made. This is used for VAT calculations. [int unsigned NULL; form-required; references country] */
	country_id: number | null;
	/** Delivery information — Delivery costs, destinations and times, per language - its own page in the shop (view deliveryinfo), which the checkout links to. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	deliveryinfo: string | null;
	deliveryinfo_de_DE: string;
	deliveryinfo_en_GB: string;
	/** Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Imprint — The imprint (legal notice, "Impressum") per language - optional: most websites keep it in their own content. Written, it has its own page in the shop (view imprint), which the checkout and the e-mail footer link to; empty, no page and no link. Versioned like the legal texts (text key imprint). [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	imprint: string | null;
	imprint_de_DE: string;
	imprint_en_GB: string;
	/** Privacy notice — The privacy notice, per language - its own page in the shop (view privacypolicy), which the checkout links to and AI agent platforms receive as the privacy policy link. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	privacypolicy: string | null;
	privacypolicy_de_DE: string;
	privacypolicy_en_GB: string;
	/** Withdrawal policy — The withdrawal (cancellation) policy, per language - formerly called the refund policy. Its own page in the shop (view refundpolicy), which the checkout links to and the order confirmation carries. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	refundpolicy: string | null;
	refundpolicy_de_DE: string;
	refundpolicy_en_GB: string;
	/** Address 1 — Street and number of the store's address, printed on quotes, invoices and e-mails. [varchar(255) NOT NULL] */
	shopaddress1: string;
	/** Address 2 — Additional line of the store's address. [varchar(255) NOT NULL] */
	shopaddress2: string;
	/** Bank account number — The national bank account number, printed on invoices where IBAN is not used. [varchar(255) NOT NULL] */
	shopbankaccount: string;
	/** Bank Account Holder — The holder of the store's bank account, printed on invoices. [varchar(255) NOT NULL] */
	shopbankaccountholder: string;
	/** Bank code — The national bank code (sort code, routing number), printed on invoices where BIC is not used. [varchar(255) NOT NULL] */
	shopbankcode: string;
	/** Bank name — The name of the store's bank, printed on invoices for bank transfer. [varchar(255) NOT NULL] */
	shopbankname: string;
	/** BIC — The BIC (SWIFT code) of the store's bank, printed on invoices. [varchar(255) NOT NULL] */
	shopbic: string;
	/** City — City of the store's address. [varchar(255) NOT NULL] */
	shopcity: string;
	/** Company name — The legal name of the company behind the store (for example "Fjordholm Möbelbau GmbH"), printed as the seller on invoices, order e-mails, documents and e-invoices. Empty means the shop name stands in for it. [varchar(255) NULL] */
	shopcompanyname: string | null;
	/** Company register — The register court and the company's number in the commercial register, printed in the seller details of mails and documents. [varchar(255) NOT NULL] */
	shopcomreg: string;
	/** Shop Description — A short description of the store, per language. ConfigBox shows it nowhere itself; templates and integrations can read it. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	shopdesc: string | null;
	shopdesc_de_DE: string;
	shopdesc_en_GB: string;
	/** Address for the store's copies — Where the store's own copies of new orders, quote requests and withdrawals go. Empty means the sales e-mail address (shopemailsales) receives them. [varchar(255) NULL] */
	shopemailcopies: string | null;
	/** Email Sales — The sales e-mail address: shown to customers and used as the sender of the store's e-mails. [varchar(255) NOT NULL] */
	shopemailsales: string;
	/** Email Support — The support e-mail address shown to customers. [varchar(255) NOT NULL] */
	shopemailsupport: string;
	/** Fax — The fax number, printed on documents when set. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	shopfax: string;
	/** IBAN — The IBAN of the store's bank account, printed on invoices. [varchar(255) NOT NULL] */
	shopiban: string;
	/** Legal Venue — The place of jurisdiction, printed in the legal notice of documents. [varchar(255) NULL] */
	shoplegalvenue: string | null;
	/** Logo — The store's logo image, used on documents and e-mails. The file name; `shoplogo_href` is its URL. [varchar(255) NOT NULL] */
	shoplogo: string;
	shoplogo_href: string;
	shoplogo_path: string;
	/** Shop Name — The shop name appears in various places like invoices, email and PDF footers, sender name of emails etc. [varchar(255) NOT NULL; form-required] */
	shopname: string;
	/** Managing director — The name of the person who manages or represents the company, as printed in the seller details of mails and documents. [varchar(255) NULL] */
	shopowner: string | null;
	/** Phone Sales — The sales phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	shopphonesales: string;
	/** Phone Support — The support phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL] */
	shopphonesupport: string;
	/** Tax registration number outside the EU — The store's registration number for a tax other than EU VAT (e.g. a Canadian GST/HST number). Invoices print it beside the first named tax: "GST 5 % on … (GST no. …)". Empty when the store has none. [varchar(255) NULL] */
	shoptaxregno: string | null;
	/** VAT IN — The store's VAT identification number, printed on invoices. [varchar(255) NOT NULL] */
	shopuid: string;
	/** Shop Website — The URL will be displayed in email and PDF footers. The scheme (http or https) is optional. [varchar(255) NULL] */
	shopwebsite: string | null;
	/** ZIP Code — Postal code of the store's address. [varchar(255) NOT NULL] */
	shopzipcode: string;
	/** State — Select the state from where sales in this store are made. This is used for VAT calculations. [int unsigned NULL; references state] */
	state_id: number | null;
	/** Terms and conditions — The terms and conditions, per language - their own page in the shop, which the checkout links to for the customer to accept. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	tac: string | null;
	tac_de_DE: string;
	tac_en_GB: string;
	/** What happens after a withdrawal — Per language: what the customer reads when they withdraw on the order's page and after it (return instructions, refund). Empty: the standard wording (KText WITHDRAWAL_AFTER_DAYS with the deadlines of the store country's law, or WITHDRAWAL_AFTER_PROMPTLY where the country rules have none). Versioned like the legal texts (text key withdrawalafter). [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	withdrawal_after: string | null;
	withdrawal_after_de_DE: string;
	withdrawal_after_en_GB: string;
	/** Model withdrawal form — The model withdrawal form, per language. Empty: the statutory model form (EU Directive 2011/83/EU, Annex I(B)) with the store's name and address. Its own printable page (view withdrawalform) and part of the order confirmation. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB] */
	withdrawalform: string | null;
	withdrawalform_de_DE: string;
	withdrawalform_en_GB: string;
	/** Augmented by getRecord(); Legacy: the display name of the country `country_id` points at, kept for old templates and invoice placeholders. Write `country_id`, never this. */
	shopcountry: string;
}

/** One #__cbx_tax_classes record, as Rovexo\CbxCore\Pricing\Models\TaxClassesModel::getRecord() returns it. */
interface ConfigboxRecordTaxClass {
	/** Default rate — The class's rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added. [decimal(4,2) unsigned NOT NULL; form-required] */
	default_tax_rate: number;
	/** EU VAT rate category — Which rate of an EU member state the class charges where no rate of its own is set for the country: `standard`, `reduced`, `reduced_low`, `super_reduced`, `zero`, `parking`; empty: the table is not used. [varchar(50) NULL; logical: enum] */
	eu_rate_category: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** External id — Identifier used by an external tax or accounting system for this class. [varchar(255) NOT NULL] */
	id_external: string;
	/** Second tax: compounded — Whether the second tax is charged on the net plus the first tax instead of on the net. [varchar(1) NOT NULL; logical: boolean; applies when tax2_enabled in [1]] */
	tax2_compound: string;
	/** Second tax: on — Whether the class has a second tax (a name or a rate of the second tax is set). Writing false clears tax2_name, tax2_rate and tax2_compound. [derived, not a column of this table; logical: boolean] */
	tax2_enabled: number;
	/** Second tax: name — Name of a second tax the default rate carries (PST, QST, RST ...), shown on a line of its own. [varchar(255) NOT NULL; applies when tax2_enabled in [1]] */
	tax2_name: string | null;
	/** Second tax: rate — Rate of the second tax in percent; null for none. The rate charged is the default rate plus this (compounded: plus this on the net and the first tax). [decimal(20,4) NULL; applies when tax2_enabled in [1]] */
	tax2_rate: number | null;
	/** Name of the tax — How documents call the tax of the default rate (GST, HST, VAT ...). Empty: the store's usual name. [varchar(255) NOT NULL] */
	tax_name: string | null;
	/** Name — Identifies the tax class where products and methods select one. [varchar(255) NOT NULL; form-required] */
	title: string;
}

/** One #__cbx_tax_exemption record, as Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel::getRecord() returns it. */
interface ConfigboxRecordTaxExemption {
	/** Certificate number — The number of the exemption certificate; documents print it. [varchar(255) NOT NULL; form-required] */
	certificate_number: string;
	/** Created — When the exemption was entered (UTC). [datetime NULL] */
	created_at: string | null;
	/** Customer — The customer (customer id) the exemption belongs to; null for an exemption of a customer group. [int unsigned NULL; references customer] */
	customer_id: number | null;
	customer_id_display_value: string | null;
	customer_company: string | null;
	customer_email: string | null;
	/** Kind — Why the customer is exempt: `resale`, `government`, `nonprofit`, `diplomatic`, `manufacturing`, `agricultural`, `other` - or a kind a store adds (event onConfigboxGetTaxExemptionTypes). [varchar(50) NOT NULL; form-required; logical: enum] */
	exemption_type: string;
	/** Expires on — The last day (Y-m-d) it counts; null for no end. [date NULL] */
	expires_on: string | null;
	/** Customer group — The customer group whose customers are exempt; null for an exemption of one customer. [int unsigned NULL; references customer-group] */
	group_id: number | null;
	group_id_display_value: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Issued by — The state or province (or authority) that issued the certificate. [varchar(255) NOT NULL] */
	issuing_region: string | null;
	/** Internal note — For the store only; never printed. [varchar(255) NOT NULL] */
	note: string | null;
	/** Active — Whether the exemption counts at all. [varchar(1) NOT NULL; logical: boolean] */
	published: string;
	/** Reason — The legal reason, free text. [varchar(255) NOT NULL] */
	reason: string | null;
	/** Countries — ISO country codes, comma-separated, of the deliveries it covers; empty for all. [varchar(255) NOT NULL] */
	scope_countries: string | null;
	/** States or provinces — ISO 3166-2 subdivision codes, comma-separated (US-TX, CA-BC); empty for every state of the countries. [varchar(255) NOT NULL] */
	scope_states: string | null;
	/** Exempt from — `all` - no tax at all; `secondary` - only the second tax of a rate (PST, QST ...), the first is charged. [varchar(50) NOT NULL; form-required; logical: enum] */
	scope_taxes: string;
	/** Changed — When it was last changed (UTC). [datetime NULL] */
	updated_at: string | null;
	/** Valid from — The first day (Y-m-d) it counts; null for no start. [date NULL] */
	valid_from: string | null;
}

/** One #__cbx_tracking_events record, as Rovexo\CbxCore\Store\Models\TrackingEventsModel::getRecord() returns it. */
interface ConfigboxRecordTrackingEvent {
	/** Buyer role — `guest`, `direct` or `sales_partner`. [varchar(16) NULL; logical: enum] */
	buyer_role: string | null;
	/** Created at — When it happened (UTC). [datetime NULL] */
	created_at: string | null;
	/** Document id — The order or quote the event belongs to. [int unsigned NULL] */
	document_id: number | null;
	/** Event name — GA4's name of the event, or a store's own. [varchar(40) NOT NULL; logical: enum] */
	event_name: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Product id — The product of the event's first item. [int unsigned NULL] */
	product_id: number | null;
	/** Sales channel — `direct` or `sales_partner`: whose sale it is. [varchar(16) NULL; logical: enum] */
	sales_channel: string | null;
	/** Send status — `none` (the browser reports), `queued`, `sending`, `sent`, `failed` or `skipped`. [varchar(16) NOT NULL; logical: enum] */
	send_status: string;
	/** Value — Net, without tax and shipping. [decimal(20,4) NULL] */
	value: number | null;
}

/** One #__cbx_webhooks record, as Rovexo\CbxCore\Api\Models\WebhooksModel::getRecord() returns it. */
interface ConfigboxRecordWebhook {
	/** Consecutive failures — Failed deliveries since the last successful one; ten pause the webhook. [int NOT NULL] */
	consecutive_failures: number;
	/** Created at — When the webhook was made. [datetime NULL] */
	created_at: string | null;
	/** Delivery mode — `immediate` (sent as the event happens) or `queued` (sent by the next delivery pass). [varchar(20) NOT NULL; form-required; logical: enum] */
	delivery_mode: string;
	/** Events — Comma-separated event keys this webhook receives, from: quote.requested, quote.prices_released, quote.accepted, quote.approval_requested, quote.approval_decided, quote.store_approval_requested, quote.store_approval_decided, quote.declined, quote.returned, quote.expired, quote.updated, quote.deal_stage_changed, quote.deal_won, quote.deal_lost, quote.deal_updated, order.created, order.status_changed, order.paid, payment.status_changed, company.created, company.updated, company.status_changed, member.added, member.changed, member.removed, account_request.created, account_request.decided, agent_request.created, agent_request.decided, invitation.sent, invitation.accepted, invitation.withdrawn, territory.assigned, territory.unassigned, product.saved, product.deleted, materials.import_finished, materials.pushed, checkout_order.status_changed, checkout_order.paid, checkout_payment.state_changed, checkout_customer.registered, machine_access.requested, machine_access.decided, machine_access.created, machine_access.secret_rotated, machine_access.revoked, recommendation.created, recommendation.assigned, recommendation.status_changed. Each delivery carries the resource the event is about exactly as its REST GET returns it. [varchar(1000) NOT NULL; form-required] */
	events: string;
	/** Extra headers — Headers added to every delivery, one `Name: value` per line. Accepted on writes, never returned. [text NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	headers: string | null;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Include materials — Whether order events carry the order-materials document. [varchar(1) NOT NULL; logical: boolean] */
	include_materials: string;
	/** Active — Whether events are delivered. Set to 0 by the system after ten consecutive failures. [varchar(1) NOT NULL; logical: boolean] */
	is_active: string;
	/** Last delivery at — When the last delivery attempt was made, whatever its outcome. [datetime NULL] */
	last_delivery_at: string | null;
	/** Last delivery status — `ok`, `failed`, or empty before the first delivery. [varchar(20) NOT NULL] */
	last_delivery_status: string;
	/** Note — A remark for the people maintaining the webhook. [text NOT NULL] */
	note: string | null;
	/** Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL] */
	ordering: number;
	/** Owner — Empty on every store webhook. A webhook a customer or sales partner made for themselves carries their customer id here and is not part of this entity - it is managed under /cbx-api/v1/my/webhooks and on the back office's Customer webhooks screen. Ignored on writes. [int unsigned NULL] */
	owner_cb_user_id: number | null;
	/** Paused at — When the system switched the webhook off after repeated failures, or empty. [datetime NULL] */
	paused_at: string | null;
	/** Paused by — Customer webhooks only: who paused it - `auto` (ten failed attempts in a row), `owner` or `store`. Empty on store webhooks. Ignored on writes. [varchar(16) NULL] */
	paused_by: string | null;
	/** Format — `cbx` (the store's own envelope, X-CBX-Signature), `acp` (ACP order webhooks: order_create / order_update with Merchant-Signature) or `ucp` (UCP order webhooks, RFC 9421 signed with the store's UCP key). The protocol formats send only order events of orders placed through that protocol. [varchar(16) NOT NULL; logical: enum] */
	payload_format: string;
	/** Signing secret — The HMAC-SHA256 secret the receiver verifies deliveries with. Accepted on writes, never returned; empty on an update keeps the stored one; empty on a create gets one generated. [varchar(500) NOT NULL; sensitive - on this server-side record, but stripped from every API read] */
	secret: string;
	/** Title — A name for the receiving system, for people. [varchar(255) NOT NULL; form-required] */
	title: string;
	/** URL — The endpoint every delivery is POSTed to. [varchar(2000) NOT NULL; form-required] */
	url: string;
	/** Verify SSL — Whether the receiver's TLS certificate is checked. [varchar(1) NOT NULL; logical: boolean] */
	verify_ssl: string;
	/** Includes partner customers — Customer webhooks only: whether it also hears about the documents of the sales partner's customers. Empty on store webhooks. Ignored on writes. [tinyint unsigned NULL; logical: boolean] */
	with_partner: string | null;
}

/** One #__cbx_webhook_deliveries record, as Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel::getRecord() returns it. */
interface ConfigboxRecordWebhookDelivery {
	/** Attempts — How many times delivery was tried. [int NOT NULL] */
	attempts: number;
	/** Created at — When the event happened. [datetime NULL] */
	created_at: string | null;
	/** Delivered at — When the receiver answered 2xx, or empty. [datetime NULL] */
	delivered_at: string | null;
	/** Event — The event key. [varchar(60) NOT NULL; logical: enum] */
	event: string;
	/** Idempotency key — The `key` in the envelope - the same on every attempt of one event. [varchar(190) NOT NULL] */
	event_key: string;
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Last attempt at — When delivery was last tried. [datetime NULL] */
	last_attempt_at: string | null;
	/** Next attempt at — When the next retry is due, or empty. [datetime NULL] */
	next_attempt_at: string | null;
	/** Payload — The JSON envelope as it was sent. Empty without `connections:manage`. [mediumtext NOT NULL] */
	payload: string | null;
	/** Response excerpt — The start of the receiver's answer, or the transport error. [varchar(500) NOT NULL] */
	response_excerpt: string;
	/** Response status — The HTTP status the receiver answered on the last attempt, or empty when it did not answer. [int NULL] */
	response_status: number | null;
	/** Status — `pending` (not yet attempted), `ok` (the receiver answered 2xx), `failed` (a retry is scheduled), `dead` (every retry failed). [varchar(20) NOT NULL; logical: enum] */
	status: string;
	/** Webhook — The webhook this delivery went to. [int unsigned NULL; form-required; references webhook] */
	webhook_id: number | null;
	webhook_id_display_value: string | null;
}

/** One #__cbx_zones record, as Rovexo\CbxCore\Store\Models\ZonesModel::getRecord() returns it. */
interface ConfigboxRecordZone {
	/** Countries — The countries in this zone, as `country` ids. Shipping methods and tax rates refer to zones. [derived array of assigned ids, from the xref table; references country] */
	countries: number[];
	/** ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL] */
	id: number;
	/** Name — Identifies the zone where delivery and tax settings select one. A zone groups countries, states or counties. [varchar(255) NOT NULL; form-required] */
	label: string;
}

/** Entity name (as the schemas and the MCP tools use it) to record type. */
interface ConfigboxRecordsByEntity {
	'address': ConfigboxRecordAddress;
	'answer': ConfigboxRecordAnswer;
	'calculation': ConfigboxRecordCalculation;
	'calculation-code': ConfigboxRecordCalculationCode;
	'calculation-matrix': ConfigboxRecordCalculationMatrix;
	'carrier-account': ConfigboxRecordCarrierAccount;
	'chat-conversation': ConfigboxRecordChatConversation;
	'chat-event': ConfigboxRecordChatEvent;
	'chat-outreach': ConfigboxRecordChatOutreach;
	'chat-recommendation': ConfigboxRecordChatRecommendation;
	'chat-recommendation-evidence': ConfigboxRecordChatRecommendationEvidence;
	'chat-recommendation-note': ConfigboxRecordChatRecommendationNote;
	'chat-turn': ConfigboxRecordChatTurn;
	'city': ConfigboxRecordCity;
	'company': ConfigboxRecordCompany;
	'connector': ConfigboxRecordConnector;
	'country': ConfigboxRecordCountry;
	'county': ConfigboxRecordCounty;
	'currency': ConfigboxRecordCurrency;
	'customer': ConfigboxRecordCustomer;
	'customer-group': ConfigboxRecordCustomerGroup;
	'deal-stage': ConfigboxRecordDealStage;
	'eu-vat-rate': ConfigboxRecordEuVatRate;
	'example': ConfigboxRecordExample;
	'materials-change': ConfigboxRecordMaterialsChange;
	'materials-group': ConfigboxRecordMaterialsGroup;
	'materials-kit': ConfigboxRecordMaterialsKit;
	'materials-kit-item': ConfigboxRecordMaterialsKitItem;
	'materials-reference': ConfigboxRecordMaterialsReference;
	'materials-row': ConfigboxRecordMaterialsRow;
	'materials-row-attribute': ConfigboxRecordMaterialsRowAttribute;
	'notification': ConfigboxRecordNotification;
	'order-line': ConfigboxRecordOrderLine;
	'order-line-config': ConfigboxRecordOrderLineConfig;
	'order-tax-rate': ConfigboxRecordOrderTaxRate;
	'page': ConfigboxRecordPage;
	'part': ConfigboxRecordPart;
	'part-source': ConfigboxRecordPartSource;
	'part-sync-run': ConfigboxRecordPartSyncRun;
	'party': ConfigboxRecordParty;
	'party-relationship': ConfigboxRecordPartyRelationship;
	'payment': ConfigboxRecordPayment;
	'payment-method': ConfigboxRecordPaymentMethod;
	'payment-provider': ConfigboxRecordPaymentProvider;
	'product': ConfigboxRecordProduct;
	'product-detail-pane': ConfigboxRecordProductDetailPane;
	'product-group-rate': ConfigboxRecordProductGroupRate;
	'product-list': ConfigboxRecordProductList;
	'product-list-assignment': ConfigboxRecordProductListAssignment;
	'product-media': ConfigboxRecordProductMedia;
	'question': ConfigboxRecordQuestion;
	'quote': ConfigboxRecordQuote;
	'quote-line': ConfigboxRecordQuoteLine;
	'quote-line-config': ConfigboxRecordQuoteLineConfig;
	'quote-tax-rate': ConfigboxRecordQuoteTaxRate;
	'regional-sales-manager': ConfigboxRecordRegionalSalesManager;
	'review': ConfigboxRecordReview;
	'sales-order': ConfigboxRecordSalesOrder;
	'sales-partner-product': ConfigboxRecordSalesPartnerProduct;
	'sales-partner-territory': ConfigboxRecordSalesPartnerTerritory;
	'salutation': ConfigboxRecordSalutation;
	'settings': ConfigboxRecordSettings;
	'shipper': ConfigboxRecordShipper;
	'shipping-method': ConfigboxRecordShippingMethod;
	'staff-activity': ConfigboxRecordStaffActivity;
	'state': ConfigboxRecordState;
	'store': ConfigboxRecordStore;
	'tax-class': ConfigboxRecordTaxClass;
	'tax-exemption': ConfigboxRecordTaxExemption;
	'tracking-event': ConfigboxRecordTrackingEvent;
	'webhook': ConfigboxRecordWebhook;
	'webhook-delivery': ConfigboxRecordWebhookDelivery;
	'zone': ConfigboxRecordZone;
}
