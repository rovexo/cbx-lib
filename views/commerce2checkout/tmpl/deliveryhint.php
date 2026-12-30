<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The Delivery section before a delivery address is known: a quiet line, not an error.
 */
?>
<div class="cb-notice cbx-delivery-hint"><?php echo ConfigboxStorefrontIconHelper::get('pin');?><span><?php echo hsc(KText::_('CBX_DELIVERY_ENTER_ADDRESS', 'Enter your delivery address to see delivery options.'));?></span></div>
