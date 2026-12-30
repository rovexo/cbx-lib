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
 * Shape of one #__cbx_webhooks record, as returned by
 * Rovexo\CbxCore\Api\Models\WebhooksModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/webhook.json.
 *
 * @property int     $consecutive_failures Consecutive failures — Failed deliveries since the last successful one; ten pause the webhook. [int NOT NULL]
 * @property ?string $created_at           Created at — When the webhook was made. [datetime NULL]
 * @property string  $delivery_mode        Delivery mode — `immediate` (sent as the event happens) or `queued` (sent by the next delivery pass). [varchar(20) NOT NULL; form-required; logical: enum]
 * @property array   $events               Events — Comma-separated event keys this webhook receives, from: quote.requested, quote.prices_released, quote.accepted, quote.approval_requested, quote.approval_decided, quote.store_approval_requested, quote.store_approval_decided, quote.declined, quote.returned, quote.expired, quote.updated, quote.deal_stage_changed, quote.deal_won, quote.deal_lost, quote.deal_updated, order.created, order.status_changed, order.paid, payment.status_changed, company.created, company.updated, company.status_changed, member.added, member.changed, member.removed, account_request.created, account_request.decided, agent_request.created, agent_request.decided, invitation.sent, invitation.accepted, invitation.withdrawn, territory.assigned, territory.unassigned, product.saved, product.deleted, materials.import_finished, materials.pushed, checkout_order.status_changed, checkout_order.paid, checkout_payment.state_changed, checkout_customer.registered, machine_access.requested, machine_access.decided, machine_access.created, machine_access.secret_rotated, machine_access.revoked, recommendation.created, recommendation.assigned, recommendation.status_changed. Each delivery carries the resource the event is about exactly as its REST GET returns it. [varchar(1000) NOT NULL; form-required]
 * @property ?string $headers              Extra headers — Headers added to every delivery, one `Name: value` per line. Accepted on writes, never returned. [text NOT NULL; sensitive - on this server-side record, but stripped from every API read]
 * @property int     $id                   ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $include_materials    Include materials — Whether order events carry the order-materials document. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $is_active            Active — Whether events are delivered. Set to 0 by the system after ten consecutive failures. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $last_delivery_at     Last delivery at — When the last delivery attempt was made, whatever its outcome. [datetime NULL]
 * @property string  $last_delivery_status Last delivery status — `ok`, `failed`, or empty before the first delivery. [varchar(20) NOT NULL]
 * @property ?string $note                 Note — A remark for the people maintaining the webhook. [text NOT NULL]
 * @property int     $ordering             Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $owner_cb_user_id     Owner — Empty on every store webhook. A webhook a customer or sales partner made for themselves carries their customer id here and is not part of this entity - it is managed under /cbx-api/v1/my/webhooks and on the back office's Customer webhooks screen. Ignored on writes. [int unsigned NULL]
 * @property ?string $paused_at            Paused at — When the system switched the webhook off after repeated failures, or empty. [datetime NULL]
 * @property ?string $paused_by            Paused by — Customer webhooks only: who paused it - `auto` (ten failed attempts in a row), `owner` or `store`. Empty on store webhooks. Ignored on writes. [varchar(16) NULL]
 * @property string  $payload_format       Format — `cbx` (the store's own envelope, X-CBX-Signature), `acp` (ACP order webhooks: order_create / order_update with Merchant-Signature) or `ucp` (UCP order webhooks, RFC 9421 signed with the store's UCP key). The protocol formats send only order events of orders placed through that protocol. [varchar(16) NOT NULL; logical: enum]
 * @property string  $secret               Signing secret — The HMAC-SHA256 secret the receiver verifies deliveries with. Accepted on writes, never returned; empty on an update keeps the stored one; empty on a create gets one generated. [varchar(500) NOT NULL; sensitive - on this server-side record, but stripped from every API read]
 * @property string  $title                Title — A name for the receiving system, for people. [varchar(255) NOT NULL; form-required]
 * @property string  $url                  URL — The endpoint every delivery is POSTed to. [varchar(2000) NOT NULL; form-required]
 * @property string  $verify_ssl           Verify SSL — Whether the receiver's TLS certificate is checked. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $with_partner         Includes partner customers — Customer webhooks only: whether it also hears about the documents of the sales partner's customers. Empty on store webhooks. Ignored on writes. [tinyint unsigned NULL; logical: boolean]
 */
class ConfigboxRecordWebhook extends stdClass {}
