<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * The sign-in in "Your details": in the page from the start and hidden until "Sign in" is used, so a password manager
 * finds e-mail and password as soon as the page is there. The same card as the sign-in page's
 * (views/user/tmpl/loginform.php, driven by configbox/loginForm), laid flat into this card (.cb-login--section).
 *
 * The card stands in the page's form, and a form cannot stand in a form: its fields name forms of their own, printed
 * after the page's form (part 'signinforms'), with form="<id>" ($this->signInFormIds). Each part that holds such
 * fields carries data-form-part="<id>".
 *
 * Parts, each overridable alone: 'signin_password' (e-mail, password, "Sign in", the passkey, the way back to the
 * details), 'signin_second' (the second step) and 'signin_recover' (a forgotten password).
 */
?>
<div class="cb-login cb-login--inplace cb-login--section commerce2-guest-signin-card" id="commerce2-guest-signin" hidden>
	<div class="cb-login-card">
		<?php
		$this->renderView('signin_password');
		$this->renderView('signin_second');
		$this->renderView('signin_recover');
		?>
	</div>
</div>
