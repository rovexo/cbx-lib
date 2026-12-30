<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Reset the sign-in of a customer who lost their passkey, app or backup codes: they get a link to set it up again.
 *
 * @var $this ConfigboxViewAdmincustomer
 */
$help = $this->signInHelp;
?>
<?php if ($help) { ?>
	<p class="alert alert-warning small cb-signin-help"><?php
		echo hsc($help->isReset()
			? KText::_('SIGNIN_HELP_WAITS', 'The sign-in was reset and is not set up again yet. If the link has run out, reset it again.')
			: sprintf(KText::_('SIGNIN_HELP_ASKED_CUSTOMER', 'Asked for help signing in on %s, with the right password.'), ConfigboxAccountSecurity::formatDate($help->askedAt)));
		echo $help->isStolen ? ' '.hsc(KText::_('SIGNIN_HELP_STOLEN', 'Device stolen.')) : '';
	?></p>
<?php } ?>
<?php if ($this->mayResetSignIn) { ?>
	<details class="cb-signin-reset"<?php echo ($help && !$help->isReset()) ? ' open' : '';?>>
		<summary class="btn btn-sm btn-outline-danger"><?php echo hsc(KText::_('SIGNIN_RESET_OPEN', 'Reset sign-in'));?></summary>
		<form method="post" action="<?php echo $this->urlResetSignIn;?>" class="mt-2 cb-signin-reset-form">
			<p class="small text-body-secondary"><?php echo hsc(KText::_('SIGNIN_RESET_CUSTOMER_TEXT', 'The old passkeys, the app and the backup codes stop working. The customer gets an e-mail with a link that works once, for 24 hours, and only together with the password.'));?></p>
			<input type="hidden" name="customer_id" value="<?php echo (int) $this->record->id;?>" />
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<div class="form-check mb-2">
				<input class="form-check-input" type="checkbox" name="spoken" value="1" id="cb-signin-reset-spoken" required />
				<label class="form-check-label" for="cb-signin-reset-spoken"><?php echo hsc(KText::_('SIGNIN_RESET_SPOKEN_CUSTOMER', 'I have spoken to the customer'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('SIGNIN_RESET_SURE_TEXT', 'Speak in person, or call a number you already know. Do not trust an e-mail or a number sent with the request.'));?></span></label>
			</div>
			<label class="form-label" for="cb-signin-reset-reason"><?php echo hsc(KText::_('SIGNIN_RESET_REASON', 'Reason'));?></label>
			<input type="text" class="form-control form-control-sm mb-2" id="cb-signin-reset-reason" name="reason" maxlength="500" autocomplete="off" required />
			<div class="form-check mb-3">
				<input class="form-check-input" type="checkbox" name="stolen" value="1" id="cb-signin-reset-stolen"<?php echo ($help && $help->isStolen) ? ' checked' : '';?> />
				<label class="form-check-label" for="cb-signin-reset-stolen"><?php echo hsc(KText::_('SIGNIN_RESET_STOLEN', 'The device was stolen'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('SIGNIN_RESET_STOLEN_CUSTOMER', 'Also signs the customer out everywhere and pauses their keys and connected apps.'));?></span></label>
			</div>
			<button type="submit" class="btn btn-sm btn-danger cb-signin-reset-submit">
				<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
				<?php echo hsc(KText::_('SIGNIN_RESET_BUTTON', 'Reset and send link'));?>
			</button>
		</form>
	</details>
	<script>
		(() => {
			const form = document.querySelector('.cb-signin-reset-form');
			form?.addEventListener('submit', () => {
				const button = form.querySelector('.cb-signin-reset-submit');
				button.querySelector('.spinner-border').classList.remove('d-none');
				button.classList.add('disabled');
			});
		})();
	</script>
<?php } ?>
