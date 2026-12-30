<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * The forms of the sign-in in "Your details" (part 'signin'): the page prints them after its own form, since a form
 * cannot stand in a form. They hold no more than the form token: the card's fields, hidden ones too, belong to them by
 * form="<id>" ($this->signInFormIds). A real form with a method and an action, so a password manager pairs e-mail and password and
 * sees the sign-in sent; configbox/loginForm sends it over XHR.
 */
$ids = $this->signInFormIds;
?>
<div class="commerce2-guest-signin-forms" hidden>
	<form id="<?php echo hsc($ids['signin']);?>" class="cb-login-form" method="post" action="<?php echo hsc($this->urlLoginTask);?>" aria-label="<?php echo hsc(KText::_('LOGIN_TITLE', 'Sign in'));?>"<?php echo $this->loginFormAttributes;?> data-msg-password-again="<?php echo hsc(KText::_('LOGIN_PASSWORD_AGAIN', 'Enter your password again.'));?>"><?php echo ConfigboxFormTokenHelper::getHiddenField();?></form>
	<form id="<?php echo hsc($ids['second']);?>" class="cb-login-second-form" method="post" novalidate="novalidate"></form>
	<form id="<?php echo hsc($ids['help']);?>" class="cb-login-help-form" method="post" novalidate="novalidate"></form>
	<form id="<?php echo hsc($ids['recover_request']);?>" class="cb-login-recover-request" method="post" novalidate="novalidate"></form>
	<form id="<?php echo hsc($ids['recover_change']);?>" class="cb-login-recover-change" method="post" novalidate="novalidate"></form>
</div>
