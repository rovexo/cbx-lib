<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// The body every delivery has. What differs per event (resource, changes, context) is in its section.
?>
<section class="cbx-webhook-docs-section" id="payload" aria-labelledby="payload-title">
	<h2 id="payload-title">The body</h2>
	<p>Every delivery is one JSON object with these fields, in this order. Fields that are missing are left out, not sent as <code>null</code>.</p>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-fields cbx-webhook-docs-envelope">
			<thead><tr><th scope="col">Field</th><th scope="col">Type</th><th scope="col">What it holds</th></tr></thead>
			<tbody>
				<tr data-field="event"><th scope="row"><code>event</code></th><td>string</td><td>The event, e.g. <code>quote.prices_released</code>. Also in <code>X-CBX-Event</code>. Switch on it.</td></tr>
				<tr data-field="id"><th scope="row"><code>id</code></th><td>string</td><td>The event's id: the same on every retry, and in each of your webhooks that gets the event. Handle each id once. Treat it as an opaque string.</td></tr>
				<tr data-field="occurredAt"><th scope="row"><code>occurredAt</code></th><td>string (date-time)</td><td>When the event happened, ISO 8601 UTC. The delivery can be later.</td></tr>
				<tr data-field="site"><th scope="row"><code>site</code></th><td>string</td><td>The shop's address. Not a proof of anything: the signature is.</td></tr>
				<tr data-field="webhook"><th scope="row"><code>webhook</code></th><td>integer</td><td>Your webhook's id. Also in <code>X-CBX-Webhook</code>.</td></tr>
				<tr data-field="resourceType"><th scope="row"><code>resourceType</code></th><td>string</td><td><code>quote</code> or <code>order</code>; <code>null</code> for the test event.</td></tr>
				<tr data-field="resourceId"><th scope="row"><code>resourceId</code></th><td>integer</td><td>The quote's or order's id, for <a href="#api">GET /v1/my/quotes/{id} or /my/orders/{id}</a>; <code>null</code> for the test event.</td></tr>
				<tr data-field="resource"><th scope="row"><code>resource</code></th><td>object</td><td>The <a href="#resource-quote">quote</a> or the <a href="#resource-order">order</a> as you saw it when the event happened; <code>null</code> for the test event.</td></tr>
				<tr data-field="changes"><th scope="row"><code>changes</code></th><td>object</td><td>Only on some events: what changed, <code>field: {from, to}</code>. See each event.</td></tr>
				<tr data-field="context"><th scope="row"><code>context</code></th><td>object</td><td>Only on some events: what the event knows beyond the document, such as the order a quote became. See each event.</td></tr>
			</tbody>
		</table>
	</div>
</section>
