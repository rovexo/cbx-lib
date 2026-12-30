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
 * WRITE shape of one #__cbx_chat_conversations record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatConversationsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatConversation.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property bool|string     $added_to_cart       Reached the cart — Whether the configuration was added to the cart during or after the conversation.
 * @property int|string      $cart_position_id    Configuration — The cart position the conversation was advising on.
 * @property string          $created_at          Started — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string      $error_count         Errors — Failures raised while answering.
 * @property int|string      $finding_count       Check findings — How many things the store's own checks noticed in an AI agent's session (answers that do not add up, missing fields, signs of being lost). Zero for conversations with visitors.
 * @property int|string      $id                  Identifies the record on an update; empty or absent on a create.
 * @property string          $in_cart_at          In the cart since — When the configuration the conversation is about entered the cart, whoever pressed the button (UTC). `added_to_cart` says that the assistant did it.
 * @property string          $lessons_learned     Analysis — Review written by the analysis pass over this conversation.
 * @property string          $lessons_learned_at  Analysed on — When the analysis pass last ran over this conversation.
 * @property string          $lessons_structured  Lessons learned, structured — The review as a JSON document: `{"version": 1, "summary": "…", "findings": {"<category>": [{"headline": "…", "detail": "…", "quote": "…"}]}}`. The categories are the recommendation stakeholders (`catalog`, `product-owner`, `developers`, `vendor`, `team`); a category without findings is absent, `quote` is the visitor's own words and absent when there are none. Null on conversations analysed before 3.8.51, which carry the prose in `lessons_learned` only.
 * @property string          $model               Model — Language model that generated the replies.
 * @property string          $page_url            Page — URL the conversation took place on.
 * @property string          $persona             Persona — Which advisor persona answered.
 * @property int|string|null $product_id          Product — The product being configured while the conversation ran.
 * @property string          $reference           Reference — Public identifier for the conversation, in the form `CADV-…`. Made for other logs to point at.
 * @property int|string      $refusal_count       Refusals — Times the advisor declined to do something it was asked.
 * @property int|string      $review_attempts     Failed review attempts — How often the review of this conversation failed since its last turn. After a few attempts the scheduled analysis no longer tries. Zero once a review is stored.
 * @property string          $review_error        Reason of the failed review — cut-off (the answer reached its length limit without a review), empty (the answer held no review), provider (the AI provider refused this request or sent nothing usable) or outage (the provider was down or took no requests; not counted as an attempt).
 * @property string          $review_error_detail Detail of the failed review — The provider and its answer in short, for example "Anthropic, HTTP 400".
 * @property string          $review_failed_at    Last failed review — When the review last failed (UTC). Empty when the last review succeeded or none was tried. A failure from before the last activity no longer counts.
 * @property string          $satisfaction        Satisfaction — Rating the customer left, when they left one.
 * @property string          $satisfaction_note   Satisfaction note — Free-text comment left with the rating.
 * @property int|string      $selection_count     Selections made — Configuration changes the advisor made on the customer's behalf.
 * @property int|string      $stuck_count         Changes that did not stick — Selections the engine accepted but that were not in place when the tool read the configuration back.
 * @property int|string      $tokens_in           Input tokens — Tokens sent to the model across the conversation.
 * @property int|string      $tokens_out          Output tokens — Tokens returned by the model across the conversation.
 * @property int|string      $turn_count          Turns — Number of exchanges in the conversation.
 * @property int|string      $unacted_cue_count   Ignored cues — Turns where the server resolved what to act on and the advisor did nothing with it.
 * @property int|string      $unfulfilled_count   Unfulfilled requests — Requests the advisor could not act on.
 * @property string          $updated_at          Last Activity — When this record was last written. Maintained automatically - never send it.
 * @property int|string      $user_id             Customer — The logged-in customer, when there was one.
 * @property int|string      $wish_count          Wishes recorded — Customer requests captured that the product could not satisfy.
 */
class ConfigboxWriteChatConversation extends stdClass {}
