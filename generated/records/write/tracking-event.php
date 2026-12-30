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
 * WRITE shape of one #__cbx_tracking_events record - the storage-data object
 * Rovexo\CbxCore\Store\Models\TrackingEventsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordTrackingEvent.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string       $buyer_role    Buyer role — `guest`, `direct` or `sales_partner`.
 * @property string       $created_at    Created at — When it happened (UTC).
 * @property int|string   $document_id   Document id — The order or quote the event belongs to.
 * @property string       $event_name    Event name — GA4's name of the event, or a store's own.
 * @property int|string   $id            Identifies the record on an update; empty or absent on a create.
 * @property int|string   $product_id    Product id — The product of the event's first item.
 * @property string       $sales_channel Sales channel — `direct` or `sales_partner`: whose sale it is.
 * @property string       $send_status   Send status — `none` (the browser reports), `queued`, `sending`, `sent`, `failed` or `skipped`.
 * @property float|string $value         Value — Net, without tax and shipping.
 */
class ConfigboxWriteTrackingEvent extends stdClass {}
