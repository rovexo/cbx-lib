<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// The quote, the order and the shapes they share, one table each (part `fields`, $this->fieldTable).
?>
<section class="cbx-webhook-docs-section" id="resources" aria-labelledby="resources-title">
	<h2 id="resources-title">The quote and the order</h2>
	<p>
		Every field, as your software receives it. <span class="cbx-webhook-docs-tag">can be null</span> means the field is
		there with <code>null</code> when it has no value. <span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-partner">Sales partners only</span>
		fields come only to the sales partner that raised the document - its customer never gets them.
		<span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-prices">Missing until priced</span> fields are left out while a
		quote waits for its prices.
	</p>
	<?php foreach ($this->fieldTables as $name => $table) {
		$this->fieldTable = $table + array('name' => $name);
		$this->renderView('fields');
	}
	$this->fieldTable = null;
	?>
</section>
