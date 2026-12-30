<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Reset the sign-in of somebody who lost their passkey, app or backup codes.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$name = $this->person->name;
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getPersonUrl($this->person));?>"><span aria-hidden="true">‹</span> <?php echo hsc($name);?></a></p>
<h1 class="cb-permissions-title"><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_TITLE', 'Reset sign-in: %s'), $name));?></h1>
<div class="cb-key-page">
	<div>
		<?php $this->renderView('helprequest'); ?>
		<form method="post" action="<?php echo hsc($this->getUrl('people'));?>" class="cb-permissions-form cb-permissions-reset" data-task="resetSignIn">
			<input type="hidden" name="person" value="<?php echo (int) $this->person->id;?>" />
			<section class="mb-4">
				<h2><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_STEP_SURE', '1. Make sure that it is %s'), $name));?></h2>
				<p><?php echo hsc(KText::_('SIGNIN_RESET_SURE_TEXT', 'Speak in person, or call a number you already know. Do not trust an e-mail or a number sent with the request.'));?></p>
				<div class="form-check">
					<input class="form-check-input" type="checkbox" name="spoken" value="1" id="cb-reset-spoken" required="required" />
					<label class="form-check-label" for="cb-reset-spoken"><strong><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_SPOKEN', 'I have spoken to %s'), $name));?></strong><span class="form-text d-block mt-0"><?php echo hsc(KText::_('SIGNIN_RESET_SPOKEN_TEXT', 'Required. Your name is kept with the reset.'));?></span></label>
				</div>
			</section>
			<section class="mb-4">
				<h2><?php echo hsc(KText::_('SIGNIN_RESET_STEP_WHY', '2. Why?'));?></h2>
				<label class="form-label" for="cb-reset-reason"><?php echo hsc(KText::_('SIGNIN_RESET_REASON', 'Reason'));?></label>
				<input type="text" class="form-control mb-3" id="cb-reset-reason" name="reason" maxlength="500" autocomplete="off" required="required" />
				<div class="form-check">
					<input class="form-check-input" type="checkbox" name="stolen" value="1" id="cb-reset-stolen"<?php echo ($this->helpRequest && $this->helpRequest->isStolen) ? ' checked="checked"' : '';?> />
					<label class="form-check-label" for="cb-reset-stolen"><strong><?php echo hsc(KText::_('SIGNIN_RESET_STOLEN', 'The device was stolen'));?></strong><span class="form-text d-block mt-0"><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_STOLEN_TEXT', 'Also signs %s out everywhere and pauses personal keys and connected Claude apps.'), $name));?></span></label>
				</div>
			</section>
			<?php $this->buttonLabel = KText::_('SIGNIN_RESET_BUTTON', 'Reset and send link'); $this->renderView('buttons');?>
		</form>
	</div>
	<aside>
		<section class="cb-permissions-card">
			<h2><?php echo hsc(KText::_('PERMISSIONS_WHAT_HAPPENS', 'What happens'));?></h2>
			<ol class="cb-permissions-steps">
				<li><?php echo hsc(KText::_('SIGNIN_RESET_HAPPENS_OLD', 'The old passkeys, the app and the backup codes stop working.'));?></li>
				<li><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_HAPPENS_MAIL', '%s gets an e-mail with a link. It works once, for 24 hours, and only together with the password.'), $name));?></li>
				<li><?php echo hsc(sprintf(KText::_('SIGNIN_RESET_HAPPENS_NEW', '%s sets up a new passkey or app and gets new backup codes.'), $name));?></li>
				<li><?php echo hsc(KText::_('SIGNIN_RESET_HAPPENS_ROLES', 'Roles stay as they are. The reset is listed in Staff activity.'));?></li>
			</ol>
		</section>
		<section class="cb-permissions-card">
			<h2><?php echo hsc(KText::_('PERMISSIONS_WHO_CAN', 'Who can do this'));?></h2>
			<p><?php echo hsc(KText::_('SIGNIN_RESET_WHO_CAN', 'People who may change this account in the user administration of your website. Nobody can reset themselves. A full administrator can only be reset by another one.'));?></p>
		</section>
	</aside>
</div>
