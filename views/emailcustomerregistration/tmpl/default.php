<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewEmailcustomerregistration
 *
 * The account the shop made: the address to sign in with, and one button to choose the password - with the
 * link written out below it for mail clients that hide buttons. No password is ever in this mail.
 */
?>
<p><?php echo hsc(ConfigboxUserHelper::getGreeting('EMAIL_CUSTOMER_REGISTRATION_SALUTATION', $this->customer->billing_first_name, $this->customer->billing_last_name, $this->customer->billing_salutation));?></p>
<p><?php echo hsc(KText::_('EMAIL_CUSTOMER_REGISTRATION_ACCOUNT_TEXT', 'We have set up your customer account. You sign in with your e-mail address and a password you choose yourself.'));?></p>
<p>
	<b><?php echo KText::_('EMAIL_CUSTOMER_REGISTRATION_USERNAME');?>: </b><span><?php echo hsc($this->customer->billing_email);?></span>
</p>
<?php if ($this->passwordSetupUrl !== '') { ?>
	<?php echo ConfigboxMailHelper::button($this->passwordSetupUrl, KText::_('EMAIL_CUSTOMER_REGISTRATION_BUTTON', 'Choose your password'), '0 0 8px 0');?>
	<?php echo ConfigboxMailHelper::smallLink($this->passwordSetupUrl);?>
	<p style="margin:0 0 16px 0;color:#454C57;font-size:13px;"><?php echo hsc($this->linkIsLasting ? KText::_('EMAIL_CUSTOMER_REGISTRATION_LINK_LASTING', 'The link has no end date. It works until you have chosen a password.') : sprintf(KText::_('EMAIL_CUSTOMER_REGISTRATION_LINK_VALID', 'The link works once, for %s days.'), ConfigboxPasswordSetup::getValidityDays()));?></p>
<?php } elseif ($this->hostSetsPassword) { ?>
	<p><?php echo hsc(KText::_('EMAIL_CUSTOMER_REGISTRATION_HOST_MAIL', 'You get a second e-mail with a link to choose your password.'));?></p>
<?php } elseif ($this->loginUrl !== '') { ?>
	<p><?php echo hsc(KText::_('EMAIL_CUSTOMER_REGISTRATION_RESET', 'To choose your password, open the sign-in page and ask for a new password with your e-mail address.'));?></p>
	<?php echo ConfigboxMailHelper::button($this->loginUrl, KText::_('EMAIL_CUSTOMER_REGISTRATION_SIGN_IN', 'Go to sign in'), '0 0 8px 0');?>
	<?php echo ConfigboxMailHelper::smallLink($this->loginUrl);?>
<?php } ?>
