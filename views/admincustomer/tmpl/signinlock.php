<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The lock after wrong passwords (ConfigboxSignInLockout): shown while the account is locked, or while
 * wrong passwords were counted lately, with Unlock now (admincustomers.unlockSignIn).
 *
 * Uses $this->signInLock (ConfigboxSignInLockout::getStateForUser(), null: nothing to show),
 * $this->urlUnlockSignIn, $this->record.
 *
 * @var $this ConfigboxViewAdmincustomer
 */
if (empty($this->signInLock)) {
	return;
}
$lock = $this->signInLock;
?>
<div class="card mt-3 cb-customer-signin-lock" data-locked="<?php echo $lock['locked'] ? '1' : '0';?>">
	<div class="card-body">
		<h2 class="h6"><?php echo KText::_('SIGNIN_LOCK_ADMIN_TITLE', 'Wrong passwords');?></h2>

		<?php if ($lock['locked']) { ?>
			<p class="small mb-2 cb-signin-lock-state">
				<span class="badge text-bg-danger"><?php echo KText::_('SIGNIN_LOCK_ADMIN_BADGE', 'Locked');?></span>
				<?php echo hsc(sprintf(KText::_('SIGNIN_LOCK_ADMIN_LOCKED', 'Too many wrong passwords: the account cannot sign in with its password until %s.'), ConfigboxAccountSecurity::formatDate($lock['lockedUntil'])));?>
			</p>
		<?php } else { ?>
			<p class="small mb-2 cb-signin-lock-state">
				<?php echo hsc(sprintf(KText::_('SIGNIN_LOCK_ADMIN_COUNTING', '%d wrong passwords since %s. At %d the account is locked for a while.'), $lock['failures'], ConfigboxAccountSecurity::formatDate($lock['since']), $lock['attempts']));?>
			</p>
		<?php } ?>

		<form method="post" action="<?php echo $this->urlUnlockSignIn;?>" class="cb-signin-unlock-form">
			<p class="small text-body-secondary mb-2"><?php echo KText::_('SIGNIN_LOCK_ADMIN_UNLOCK_TEXT', 'Unlock now lets the customer sign in with their password at once, and the count starts over. If you do not know who tried, ask the customer to reset their password instead.');?></p>
			<input type="hidden" name="customer_id" value="<?php echo (int) $this->record->id;?>" />
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<button type="submit" class="btn btn-sm btn-outline-primary cb-signin-unlock-submit">
				<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
				<?php echo KText::_('SIGNIN_LOCK_ADMIN_UNLOCK', 'Unlock now');?>
			</button>
		</form>
		<script>
			(() => {
				const form = document.querySelector('.cb-signin-unlock-form');
				form?.addEventListener('submit', () => {
					const button = form.querySelector('.cb-signin-unlock-submit');
					button.querySelector('.spinner-border').classList.remove('d-none');
					button.classList.add('disabled');
				});
			})();
		</script>
	</div>
</div>
