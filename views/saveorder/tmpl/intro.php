<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One line on what saving does - on the page and in the dialog.
 *
 * @var $this ConfigboxViewSaveorder
 */
?>
<p class="cb-save-cart-lead">
	<?php if ($this->isSignedIn) { ?>
		<?php echo KText::_('SAVE_CART_LEAD_SIGNED_IN', 'We keep this cart in your account, so you can come back to it any time.');?>
	<?php } else { ?>
		<?php echo KText::_('SAVE_CART_LEAD_GUEST', 'We keep this cart in a customer account for you. If you have none yet, we set one up and send you the access details by e-mail.');?>
	<?php } ?>
</p>
