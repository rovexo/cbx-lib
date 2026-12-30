<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\TrackingEventsModel::getPropertyDefinitions()
 * Table:      #__cbx_tracking_events
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\TrackingEventsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_tracking_events record, as returned by
 * Rovexo\CbxCore\Store\Models\TrackingEventsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/tracking-event.json.
 *
 * @property ?string $buyer_role    Buyer role — `guest`, `direct` or `sales_partner`. [varchar(16) NULL; logical: enum]
 * @property ?string $created_at    Created at — When it happened (UTC). [datetime NULL]
 * @property ?int    $document_id   Document id — The order or quote the event belongs to. [int unsigned NULL]
 * @property string  $event_name    Event name — GA4's name of the event, or a store's own. [varchar(40) NOT NULL; logical: enum]
 * @property int     $id            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $product_id    Product id — The product of the event's first item. [int unsigned NULL]
 * @property ?string $sales_channel Sales channel — `direct` or `sales_partner`: whose sale it is. [varchar(16) NULL; logical: enum]
 * @property string  $send_status   Send status — `none` (the browser reports), `queued`, `sending`, `sent`, `failed` or `skipped`. [varchar(16) NOT NULL; logical: enum]
 * @property ?float  $value         Value — Net, without tax and shipping. [decimal(20,4) NULL]
 */
class ConfigboxRecordTrackingEvent extends stdClass {}
