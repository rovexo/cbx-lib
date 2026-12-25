<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * Under the guest's e-mail field (part of 'default'): the address typed has an account. configbox/guestdetails shows the
 * notice once the field is left with such an address and hides it again as the address changes; "Sign in" switches the
 * card to the sign-in with the address filled in. The visitor may also carry on with the other fields.
 *
 * The outer element is always there and polite, so screen readers hear the notice when it appears. Keep the classes
 * commerce2-guest-account-notice (the notice, hidden until needed) and commerce2-guest-account-signin (the button).
 */
?>
<div class="commerce2-guest-account-notice-place" aria-live="polite">
	<div class="cb-notice commerce2-guest-account-notice" hidden>
		<p class="commerce2-guest-account-notice-text"><?php echo KText::_('COMMERCE2_GUEST_ACCOUNT_NOTICE', 'This address has an account. Sign in to use your saved addresses and prices.');?></p>
		<p class="commerce2-guest-account-notice-action">
			<button type="button" class="cb-btn cb-btn-outline cb-btn-sm commerce2-guest-account-signin" aria-controls="commerce2-guest-signin"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></button>
		</p>
	</div>
</div>
