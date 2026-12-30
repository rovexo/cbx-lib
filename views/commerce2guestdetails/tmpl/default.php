<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * "Your details" of a visitor, with "Have an account? Sign in" on the title row: a link to the sign-in page, which
 * configbox/guestdetails turns into a switch of this card to the sign-in (part 'signin', in the page from the start and
 * hidden until used). The title says which it shows (data-text-*). The fields post as guest_email, guest_first_name,
 * guest_last_name, guest_company and guest_phone; each has its message line under it ("<id>_error",
 * configbox/fielderrors). Where the address typed has an account already, the card switches to the sign-in with it.
 *
 * Auto-fill: every field names its token through $this->getAutocomplete() - in the checkout with the group "shipping", so
 * the browser fills the details and the delivery address in one go ($this->autofillSection). With $this->floatingLabels
 * (the dialog "Add to a quote") each field gets the empty placeholder the labels inside the fields need (.cb-float-fields).
 *
 * Hooks: .commerce2-guest-details (the card, data-mode="details" | "signin"), .commerce2-guest-signin-link (the button on
 * the title row), .commerce2-guest-fields (the details), #commerce2-guest-signin (the sign-in).
 */
?>
<section class="<?php echo $this->isCard ? 'cb-card cb-section ' : '';?>commerce2-section commerce2-guest-details" data-section="guest" data-mode="details" aria-labelledby="commerce2-section-title-guest"
	data-check-url="<?php echo hsc($this->urlCheck);?>"
	data-return-url="<?php echo hsc($this->urlReturn);?>"
	data-text-prices-changed="<?php echo hsc(KText::_('COMMERCE2_GUEST_PRICES_CHANGED', 'You are signed in. The total now follows the prices and taxes of your customer account.'));?>">
	<div class="cb-section-head commerce2-section-head commerce2-guest-head">
		<h2 class="<?php echo $this->isCard ? 'cb-section-title' : 'cb-title';?> commerce2-section-title" id="commerce2-section-title-guest" tabindex="-1"
			data-text-details="<?php echo hsc(KText::_('COMMERCE2_GUEST_TITLE', 'Your details'));?>"
			data-text-signin="<?php echo hsc(KText::_('LOGIN_TITLE', 'Sign in'));?>"
			data-text-second="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_TITLE', 'Confirm it is you'));?>"
			data-text-recover="<?php echo hsc(KText::_('LOGIN_RECOVER_TITLE', 'Set a new password'));?>"><?php echo KText::_('COMMERCE2_GUEST_TITLE', 'Your details');?></h2>
		<?php // A link for who has no script: the sign-in page, which leads back here. configbox/guestdetails switches the card instead. ?>
		<p class="commerce2-guest-signin"><?php echo KText::_('COMMERCE2_GUEST_SIGNIN_QUESTION', 'Have an account?');?>
			<a class="cb-btn cb-btn-outline cb-btn-sm commerce2-guest-signin-link" rel="nofollow" href="<?php echo hsc($this->urlSignIn);?>" aria-controls="commerce2-guest-signin"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></a></p>
	</div>
	<div class="commerce2-section-body commerce2-guest-fields">

		<div class="commerce2-field">
			<label class="cb-label" for="guest_email"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address');?></label>
			<input class="cb-field" type="email" id="guest_email" name="guest_email" autocomplete="<?php echo hsc($this->getAutocomplete('email'));?>" inputmode="email" autocapitalize="off" spellcheck="false"<?php echo $this->placeholderAttribute;?> maxlength="255" value="<?php echo hsc($this->getEntry('guest_email'));?>" data-required="1" data-validate="email" aria-required="true" aria-describedby="guest_email_hint guest_email_error"
				data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.'));?>"
				data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'));?>" />
			<p class="cb-hint" id="guest_email_hint"><?php echo hsc($this->emailHint);?></p>
			<p class="cb-error-text commerce2-field-error commerce2-guest-email-error" id="guest_email_error" aria-live="polite"></p>
			<?php $this->renderView('accountnotice'); ?>
		</div>

		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label class="cb-label" for="guest_first_name"><?php echo KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name');?></label>
				<input class="cb-field" type="text" id="guest_first_name" name="guest_first_name" autocomplete="<?php echo hsc($this->getAutocomplete('given-name'));?>"<?php echo $this->placeholderAttribute;?> maxlength="100" value="<?php echo hsc($this->getEntry('guest_first_name'));?>" data-required="1" aria-required="true" aria-describedby="guest_first_name_error"
					data-message-missing="<?php echo hsc(KText::_('CUSTOMER_FIELD_FIRST_NAME_MISSING', 'Enter the first name.'));?>" />
				<p class="cb-error-text commerce2-field-error" id="guest_first_name_error"></p>
			</div>
			<div class="commerce2-field">
				<label class="cb-label" for="guest_last_name"><?php echo KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name');?></label>
				<input class="cb-field" type="text" id="guest_last_name" name="guest_last_name" autocomplete="<?php echo hsc($this->getAutocomplete('family-name'));?>"<?php echo $this->placeholderAttribute;?> maxlength="100" value="<?php echo hsc($this->getEntry('guest_last_name'));?>" data-required="1" aria-required="true" aria-describedby="guest_last_name_error"
					data-message-missing="<?php echo hsc(KText::_('CUSTOMER_FIELD_LAST_NAME_MISSING', 'Enter the last name.'));?>" />
				<p class="cb-error-text commerce2-field-error" id="guest_last_name_error"></p>
			</div>
		</div>

		<?php if ($this->asksCompany) { ?>
			<div class="commerce2-field">
				<label class="cb-label" for="guest_company"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_ORG');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
				<input class="cb-field" type="text" id="guest_company" name="guest_company" autocomplete="<?php echo hsc($this->getAutocomplete('organization'));?>"<?php echo $this->placeholderAttribute;?> maxlength="255" value="<?php echo hsc($this->getEntry('guest_company'));?>" />
			</div>
		<?php } ?>

		<div class="commerce2-field commerce2-field-phone">
			<label class="cb-label" for="guest_phone"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_PHONE', 'Phone');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
			<?php // The country code follows the country of the delivery address, where the page asks for one ?>
			<?php echo ConfigboxPhoneHelper::renderField('guest_phone', $this->getEntry('guest_phone'), array_merge(array('autocomplete' => $this->autofillSection, 'attributes' => $this->floatingLabels ? array('placeholder' => ' ') : array()), ($this->purpose === ConfigboxGuestAccount::PURPOSE_ORDER) ? array('countryField' => 'ship_country_code') : array()));?>
		</div>

	</div>

	<?php $this->renderView('signin'); ?>
</section>
