<?php
defined('CB_VALID_ENTRY') or die();
/**
 * For customers with an account, above the form of a guest (Settings, "show_recurring_login_cart"): Sign in opens the
 * store's sign-in card in a dialog (configbox/loginModal), then the form loads again with their address.
 *
 * @var $this ConfigboxViewCustomerform
 */
?>
<div class="recurring-customer-login">
	<p class="recurring-customer-login-text"><?php echo KText::_('CUSTOMER_FORM_SIGN_IN_LEAD', 'Do you have an account? Sign in and we fill in your address.');?></p>
	<button type="button" class="cb-btn cb-btn-outline trigger-customer-sign-in">
		<span class="cb-btn-label-idle"><?php echo KText::_('LOGIN_SUBMIT', 'Sign in');?></span>
		<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('LOGIN_SUBMIT', 'Sign in'));?>"></span>
	</button>
</div>
