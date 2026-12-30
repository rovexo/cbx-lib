<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel::getPropertyDefinitions()
 * Table:      #__cbx_webhook_deliveries
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_webhook_deliveries record - the storage-data object
 * Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordWebhookDelivery.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $attempts         Attempts — How many times delivery was tried.
 * @property string          $created_at       Created at — When the event happened.
 * @property string          $delivered_at     Delivered at — When the receiver answered 2xx, or empty.
 * @property string          $event            Event — The event key.
 * @property string          $event_key        Idempotency key — The `key` in the envelope - the same on every attempt of one event.
 * @property int|string      $id               Identifies the record on an update; empty or absent on a create.
 * @property string          $last_attempt_at  Last attempt at — When delivery was last tried.
 * @property string          $next_attempt_at  Next attempt at — When the next retry is due, or empty.
 * @property string          $response_excerpt Response excerpt — The start of the receiver's answer, or the transport error.
 * @property int|string      $response_status  Response status — The HTTP status the receiver answered on the last attempt, or empty when it did not answer.
 * @property string          $status           Status — `pending` (not yet attempted), `ok` (the receiver answered 2xx), `failed` (a retry is scheduled), `dead` (every retry failed).
 * @property int|string|null $webhook_id       Webhook — The webhook this delivery went to.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - payload (json)
 */
class ConfigboxWriteWebhookDelivery extends stdClass {}
