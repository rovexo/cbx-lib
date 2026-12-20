<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Declined, or not started: configbox/commerce2payment fills the title and the text and shows the box.
 */
?>
<div class="cb-payment-message commerce2-bridge-error" role="alert" tabindex="-1" hidden="hidden">
	<?php echo ConfigboxStorefrontIconHelper::get('alert');?>
	<p class="cb-payment-message-title"></p>
	<p class="cb-payment-message-text"></p>
</div>
