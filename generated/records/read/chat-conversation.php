<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatConversationsModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_conversations
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatConversationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_chat_conversations record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatConversationsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-conversation.json.
 *
 * @property string  $added_to_cart            Reached the cart — Whether the configuration was added to the cart during or after the conversation. [varchar(1) NOT NULL; logical: boolean]
 * @property ?int    $cart_position_id         Configuration — The cart position the conversation was advising on. [int unsigned NULL]
 * @property ?string $created_at               Started — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property int     $error_count              Errors — Failures raised while answering. [int unsigned NOT NULL]
 * @property int     $finding_count            Check findings — How many things the store's own checks noticed in an AI agent's session (answers that do not add up, missing fields, signs of being lost). Zero for conversations with visitors. [int unsigned NOT NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $in_cart_at               In the cart since — When the configuration the conversation is about entered the cart, whoever pressed the button (UTC). `added_to_cart` says that the assistant did it. [datetime NULL]
 * @property ?string $lessons_learned          Analysis — Review written by the analysis pass over this conversation. [mediumtext NULL]
 * @property ?string $lessons_learned_at       Analysed on — When the analysis pass last ran over this conversation. [datetime NULL]
 * @property ?string $lessons_structured       Lessons learned, structured — The review as a JSON document: `{"version": 1, "summary": "…", "findings": {"<category>": [{"headline": "…", "detail": "…", "quote": "…"}]}}`. The categories are the recommendation stakeholders (`catalog`, `product-owner`, `developers`, `vendor`, `team`); a category without findings is absent, `quote` is the visitor's own words and absent when there are none. Null on conversations analysed before 3.8.51, which carry the prose in `lessons_learned` only. [mediumtext NULL]
 * @property string  $model                    Model — Language model that generated the replies. [varchar(64) NOT NULL]
 * @property string  $page_url                 Page — URL the conversation took place on. [varchar(1024) NOT NULL]
 * @property string  $persona                  Persona — Which advisor persona answered. [varchar(20) NOT NULL]
 * @property ?int    $product_id               Product — The product being configured while the conversation ran. [int unsigned NULL; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $reference                Reference — Public identifier for the conversation, in the form `CADV-…`. Made for other logs to point at. [varchar(255) NOT NULL; form-required]
 * @property int     $refusal_count            Refusals — Times the advisor declined to do something it was asked. [int unsigned NOT NULL]
 * @property int     $review_attempts          Failed review attempts — How often the review of this conversation failed since its last turn. After a few attempts the scheduled analysis no longer tries. Zero once a review is stored. [int unsigned NOT NULL]
 * @property ?string $review_error             Reason of the failed review — cut-off (the answer reached its length limit without a review), empty (the answer held no review), provider (the AI provider refused this request or sent nothing usable) or outage (the provider was down or took no requests; not counted as an attempt). [varchar(20) NULL]
 * @property ?string $review_error_detail      Detail of the failed review — The provider and its answer in short, for example "Anthropic, HTTP 400". [varchar(255) NULL]
 * @property ?string $review_failed_at         Last failed review — When the review last failed (UTC). Empty when the last review succeeded or none was tried. A failure from before the last activity no longer counts. [datetime NULL]
 * @property ?string $satisfaction             Satisfaction — Rating the customer left, when they left one. [varchar(20) NULL]
 * @property ?string $satisfaction_note        Satisfaction note — Free-text comment left with the rating. [varchar(500) NULL]
 * @property int     $selection_count          Selections made — Configuration changes the advisor made on the customer's behalf. [int unsigned NOT NULL]
 * @property int     $stuck_count              Changes that did not stick — Selections the engine accepted but that were not in place when the tool read the configuration back. [int unsigned NOT NULL]
 * @property int     $tokens_in                Input tokens — Tokens sent to the model across the conversation. [int unsigned NOT NULL]
 * @property int     $tokens_out               Output tokens — Tokens returned by the model across the conversation. [int unsigned NOT NULL]
 * @property int     $turn_count               Turns — Number of exchanges in the conversation. [int unsigned NOT NULL]
 * @property int     $unacted_cue_count        Ignored cues — Turns where the server resolved what to act on and the advisor did nothing with it. [int unsigned NOT NULL]
 * @property int     $unfulfilled_count        Unfulfilled requests — Requests the advisor could not act on. [int unsigned NOT NULL]
 * @property ?string $updated_at               Last Activity — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 * @property ?int    $user_id                  Customer — The logged-in customer, when there was one. [int unsigned NULL]
 * @property int     $wish_count               Wishes recorded — Customer requests captured that the product could not satisfy. [int unsigned NOT NULL]
 */
class ConfigboxRecordChatConversation extends stdClass {}
