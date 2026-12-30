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
 * Shape of one #__cbx_webhook_deliveries record, as returned by
 * Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/webhook-delivery.json.
 *
 * @property int     $attempts                 Attempts — How many times delivery was tried. [int NOT NULL]
 * @property ?string $created_at               Created at — When the event happened. [datetime NULL]
 * @property ?string $delivered_at             Delivered at — When the receiver answered 2xx, or empty. [datetime NULL]
 * @property string  $event                    Event — The event key. [varchar(60) NOT NULL; logical: enum]
 * @property string  $event_key                Idempotency key — The `key` in the envelope - the same on every attempt of one event. [varchar(190) NOT NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $last_attempt_at          Last attempt at — When delivery was last tried. [datetime NULL]
 * @property ?string $next_attempt_at          Next attempt at — When the next retry is due, or empty. [datetime NULL]
 * @property ?string $payload                  Payload — The JSON envelope as it was sent. Empty without `connections:manage`. [mediumtext NOT NULL]
 * @property string  $response_excerpt         Response excerpt — The start of the receiver's answer, or the transport error. [varchar(500) NOT NULL]
 * @property ?int    $response_status          Response status — The HTTP status the receiver answered on the last attempt, or empty when it did not answer. [int NULL]
 * @property string  $status                   Status — `pending` (not yet attempted), `ok` (the receiver answered 2xx), `failed` (a retry is scheduled), `dead` (every retry failed). [varchar(20) NOT NULL; logical: enum]
 * @property ?int    $webhook_id               Webhook — The webhook this delivery went to. [int unsigned NULL; form-required; references webhook]
 * @property ?string $webhook_id_display_value derived; display value of the referenced record, NULL when unset
 */
class ConfigboxRecordWebhookDelivery extends stdClass {}
