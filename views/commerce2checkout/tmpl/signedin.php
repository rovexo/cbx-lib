<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * "Signed in as <name> · <e-mail>" with "Sign out", above the saved addresses of a customer who is signed in
 * ($this->signedInName, $this->signedInEmail). Sign out goes through configbox/signout (.cb-sign-out) and leads to
 * $this->urlAfterSignOut.
 */
if ($this->signedInName === '') {
	return;
}
?>
<div class="commerce2-signed-in-as">
	<p class="commerce2-signed-in-as-who">
		<?php echo sprintf(hsc(KText::_('SIGNED_IN_BAR_AS', 'Signed in as %s')), '<strong>'.hsc($this->signedInName).'</strong>');?>
		<?php if ($this->signedInEmail !== '' && $this->signedInEmail !== $this->signedInName) { ?>
			<span class="commerce2-signed-in-as-email"><?php echo hsc($this->signedInEmail);?></span>
		<?php } ?>
	</p>
	<button type="button" class="cb-link cb-sign-out commerce2-sign-out" data-return="<?php echo hsc($this->urlAfterSignOut);?>" data-busy-label="<?php echo hsc(KText::_('COMMERCE2_CHECKOUT_SIGNING_OUT', 'Signing out...'));?>"><?php echo KText::_('COMMERCE2_CHECKOUT_SIGN_OUT', 'Sign out');?></button>
</div>
