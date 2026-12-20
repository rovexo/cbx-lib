<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2customer
 *
 * What the customer's own AI assistants did in their name - the agent activity log's panel, the same
 * block the partner area and the account page show. It brings its own styles and script.
 */
?>
<div class="cb-card c2p-card commerce2-customer-agent-activity">
	<?php echo ConfigboxViewAccountagentactivity::getPanelHtml(false);?>
</div>
