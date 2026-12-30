<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Api\Models\WebhooksModel::getPropertyDefinitions()
 * Table:      #__cbx_webhooks
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Api\Models\WebhooksModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_webhooks record - the storage-data object
 * Rovexo\CbxCore\Api\Models\WebhooksModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordWebhook.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string  $consecutive_failures Consecutive failures — Failed deliveries since the last successful one; ten pause the webhook.
 * @property string      $created_at           Created at — When the webhook was made.
 * @property string      $delivery_mode        Delivery mode — `immediate` (sent as the event happens) or `queued` (sent by the next delivery pass).
 * @property array       $events               Events — Comma-separated event keys this webhook receives, from: quote.requested, quote.prices_released, quote.accepted, quote.approval_requested, quote.approval_decided, quote.store_approval_requested, quote.store_approval_decided, quote.declined, quote.returned, quote.expired, quote.updated, quote.deal_stage_changed, quote.deal_won, quote.deal_lost, quote.deal_updated, order.created, order.status_changed, order.paid, payment.status_changed, company.created, company.updated, company.status_changed, member.added, member.changed, member.removed, account_request.created, account_request.decided, agent_request.created, agent_request.decided, invitation.sent, invitation.accepted, invitation.withdrawn, territory.assigned, territory.unassigned, product.saved, product.deleted, materials.import_finished, materials.pushed, checkout_order.status_changed, checkout_order.paid, checkout_payment.state_changed, checkout_customer.registered, machine_access.requested, machine_access.decided, machine_access.created, machine_access.secret_rotated, machine_access.revoked, recommendation.created, recommendation.assigned, recommendation.status_changed. Each delivery carries the resource the event is about exactly as its REST GET returns it. A shape the property declares - see the JSON schema.
 * @property string      $headers              Extra headers — Headers added to every delivery, one `Name: value` per line. Accepted on writes, never returned. Sensitive: stored, never returned by an API read.
 * @property int|string  $id                   Identifies the record on an update; empty or absent on a create.
 * @property bool|string $include_materials    Include materials — Whether order events carry the order-materials document.
 * @property bool|string $is_active            Active — Whether events are delivered. Set to 0 by the system after ten consecutive failures.
 * @property string      $last_delivery_at     Last delivery at — When the last delivery attempt was made, whatever its outcome.
 * @property string      $last_delivery_status Last delivery status — `ok`, `failed`, or empty before the first delivery.
 * @property string      $note                 Note — A remark for the people maintaining the webhook.
 * @property int|string  $ordering             Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string  $owner_cb_user_id     Owner — Empty on every store webhook. A webhook a customer or sales partner made for themselves carries their customer id here and is not part of this entity - it is managed under /cbx-api/v1/my/webhooks and on the back office's Customer webhooks screen. Ignored on writes.
 * @property string      $paused_at            Paused at — When the system switched the webhook off after repeated failures, or empty.
 * @property string      $paused_by            Paused by — Customer webhooks only: who paused it - `auto` (ten failed attempts in a row), `owner` or `store`. Empty on store webhooks. Ignored on writes.
 * @property string      $payload_format       Format — `cbx` (the store's own envelope, X-CBX-Signature), `acp` (ACP order webhooks: order_create / order_update with Merchant-Signature) or `ucp` (UCP order webhooks, RFC 9421 signed with the store's UCP key). The protocol formats send only order events of orders placed through that protocol.
 * @property string      $secret               Signing secret — The HMAC-SHA256 secret the receiver verifies deliveries with. Accepted on writes, never returned; empty on an update keeps the stored one; empty on a create gets one generated. Sensitive: stored, never returned by an API read.
 * @property string      $title                Title — A name for the receiving system, for people.
 * @property string      $url                  URL — The endpoint every delivery is POSTed to.
 * @property bool|string $verify_ssl           Verify SSL — Whether the receiver's TLS certificate is checked.
 * @property bool|string $with_partner         Includes partner customers — Customer webhooks only: whether it also hears about the documents of the sales partner's customers. Empty on store webhooks. Ignored on writes.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - deliveries (childentries)
 */
class ConfigboxWriteWebhook extends stdClass {}
