<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The way out of the second step for somebody who has no passkey, app or backup code any more: ask the store for help.
 * Part of the sign-in form (loginform.php); configbox/loginForm sends it.
 *
 * @var $this ConfigboxViewUser
 */
$idPrefix = $this->loginHelpIdPrefix;
// Where the part stands in another form, its fields name theirs
$formId = $this->loginHelpFormId;
$formAttribute = ($formId !== '') ? ' form="'.hsc($formId).'"' : '';
$storeName = ConfigboxInvitationHelper::getStoreName();
?>
<details class="cb-login-help">
	<summary class="cb-login-help-open"><?php echo hsc(KText::_('LOGIN_HELP_OPEN', 'I have none of these any more'));?></summary>
	<<?php echo ($formId !== '') ? 'div class="cb-login-help-form" data-form-part="'.hsc($formId).'"' : 'form class="cb-login-help-form" method="post" novalidate="novalidate"';?>>
		<p class="cb-login-hint"><?php echo hsc(sprintf(KText::_('LOGIN_HELP_TEXT', 'Ask %s for help. Somebody makes sure that it is you and sends you a link to set up your sign-in again.'), $storeName));?></p>
		<fieldset>
			<legend class="form-label"><?php echo hsc(KText::_('LOGIN_HELP_WHAT', 'What happened?'));?></legend>
			<div class="form-check"><input class="form-check-input" type="radio"<?php echo $formAttribute;?> name="stolen" value="0" id="<?php echo hsc($idPrefix);?>help_lost" checked="checked" /><label class="form-check-label" for="<?php echo hsc($idPrefix);?>help_lost"><?php echo hsc(KText::_('LOGIN_HELP_LOST', 'My device is lost, broken or replaced'));?></label></div>
			<div class="form-check"><input class="form-check-input" type="radio"<?php echo $formAttribute;?> name="stolen" value="1" id="<?php echo hsc($idPrefix);?>help_stolen" /><label class="form-check-label" for="<?php echo hsc($idPrefix);?>help_stolen"><?php echo hsc(KText::_('LOGIN_HELP_STOLEN', 'My device was stolen'));?><span class="cb-login-hint"><?php echo hsc(KText::_('LOGIN_HELP_STOLEN_TEXT', 'You are signed out everywhere at once and your keys are paused.'));?></span></label></div>
		</fieldset>
		<button type="submit"<?php echo $formAttribute;?> class="btn btn-outline-secondary cb-login-help-submit" data-busy-label="<?php echo hsc(KText::_('LOGIN_HELP_SENDING', 'Sending...'));?>">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo hsc(KText::_('LOGIN_HELP_SUBMIT', 'Ask for help'));?></span>
		</button>
	</<?php echo ($formId !== '') ? 'div' : 'form';?>>
</details>
<div class="alert alert-success cb-login-help-done" role="status" hidden></div>
