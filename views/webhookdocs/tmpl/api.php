<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// Reading the current state and managing webhooks with an API key from the account, and the error answers.
$base = $this->apiBaseUrl;
?>
<section class="cbx-webhook-docs-section" id="api" aria-labelledby="api-title">
	<h2 id="api-title">With an API key</h2>
	<p>
		An API key made in the account (tab <strong>AI agents</strong>, <strong>API keys</strong>) reads what the webhooks
		deliver, and manages the webhooks. Send it as <code>Authorization: Bearer &lt;key&gt;</code>. Every path starts with
		<code class="cbx-webhook-docs-base"><?php echo hsc($base);?></code>. Answers are JSON: <code>{"data": …, "meta": …}</code>
		on success, a problem document (<code>application/problem+json</code>) otherwise.
	</p>

	<h3>Read the current state</h3>
	<p>
		A delivery holds the document as it was at the event. For the state now - after a retry, or to catch up after a pause -
		read it with the <code>resourceId</code> of the delivery:
	</p>
	<pre class="cbx-webhook-docs-code cbx-webhook-docs-curl"><code>curl -H "Authorization: Bearer $CBX_API_KEY" <?php echo hsc($base);?>/my/quotes/1042</code></pre>
	<p>
		It answers <code>200</code> with the quote under <code>data</code> - the same fields as <code>resource</code> - or
		<code>404</code> when the key may not (or no longer) see it. The documents of a sales partner's customers need a key with
		<code>partner:view</code> (the presets "Read my customers, their quotes and orders" and "Keep my customers in sync").
	</p>

	<h3>Manage webhooks</h3>
	<p>Reading needs a key that may read the account; setting up, changing and deleting needs <code>account:manage</code> - the presets "Configure products and request quotes", "Order - within the limits" and "Keep my customers in sync". A webhook made with a key hears about the documents of a sales partner's customers only when the key has <code>partner:view</code>.</p>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-endpoints">
			<thead><tr><th scope="col">Request</th><th scope="col">Needs</th><th scope="col">Answer</th></tr></thead>
			<tbody>
			<?php foreach ($this->endpoints as $endpoint) { ?>
				<tr data-endpoint="<?php echo hsc($endpoint[0].' '.$endpoint[1]);?>">
					<th scope="row"><code><?php echo hsc($endpoint[0]);?> <?php echo hsc($endpoint[1]);?></code></th>
					<td><code><?php echo hsc($endpoint[2]);?></code></td>
					<td><?php echo $this->formatText($endpoint[3]);?></td>
				</tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
	<p>A webhook as the API shows it:</p>
	<pre class="cbx-webhook-docs-code"><code><?php echo $this->formatJson(array(
		'id' => 17,
		'name' => 'ERP orders',
		'url' => 'https://erp.example.com/hooks/shop',
		'events' => array('quote.prices_released', 'order.created', 'order.status_changed'),
		'status' => 'active',
		'pausedBy' => null,
		'pausedAt' => null,
		'consecutiveFailures' => 0,
		'lastDelivery' => array('at' => '2026-11-24T09:16:10Z', 'status' => 'ok'),
		'includesPartnerCustomers' => false,
		'createdAt' => '2026-11-02T14:20:00Z',
	));?></code></pre>

	<h3>Error answers</h3>
	<p>Branch on <code>code</code>, never on <code>detail</code>: codes stay, the wording can change.</p>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-errors">
			<thead><tr><th scope="col">Status</th><th scope="col">code</th><th scope="col">When</th></tr></thead>
			<tbody>
			<?php foreach ($this->errors as $error) { ?>
				<tr data-code="<?php echo hsc($error[1]);?>"><td><?php echo (int) $error[0];?></td><th scope="row"><code><?php echo hsc($error[1]);?></code></th><td><?php echo $this->formatText($error[2]);?></td></tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
	<p>For example, setting up a webhook to an address that is not https:</p>
	<pre class="cbx-webhook-docs-code"><code><?php echo $this->formatJson(array(
		'type' => ConfigboxApiResponse::TYPE_BASE.'validation-failed',
		'title' => 'Validation failed',
		'status' => 422,
		'code' => 'VALIDATION_FAILED',
		'detail' => 'Please enter a complete address that starts with https://.',
		'errors' => array(array('code' => 'VALIDATION_FAILED', 'message' => 'Please enter a complete address that starts with https://.')),
		'validationIssues' => array(array('field' => 'url', 'code' => 'INVALID', 'message' => 'Please enter a complete address that starts with https://.')),
	));?></code></pre>
</section>
