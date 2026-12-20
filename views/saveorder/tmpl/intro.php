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
		<?php echo KText::_('SAVE_CART_LEAD_GUEST', 'We keep this cart in a customer account for you. If you have none yet, we set one up and send you a link by e-mail to choose your password.');?>
	<?php } ?>
</p>
