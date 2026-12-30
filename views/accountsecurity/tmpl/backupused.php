<?php
defined('CB_VALID_ENTRY') or die();
/**
 * After a sign-in with a backup code: remove a device that is gone, and go on.
 *
 * @var $this ConfigboxViewAccountsecurity
 */
$left = $this->backupCodes ? (int) $this->backupCodes['remaining'] : 0;
?>
<section class="cb-card c2p-card c2p-status cb-account-security-backup-used">
	<h2><?php echo hsc(KText::_('ACCOUNT_SECURITY_BACKUP_USED_TITLE', 'You signed in with a backup code'));?></h2>
	<p><?php echo hsc(KText::_('ACCOUNT_SECURITY_BACKUP_USED_TEXT', 'Is your device gone? Then remove its app or passkey below, and set up your new device.'));?></p>
	<p><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_BACKUP_LEFT', '%d of 10 codes left'), $left));?></p>
	<div class="c2p-actions">
		<a class="cb-btn cb-btn-outline cb-account-security-continue" href="<?php echo hsc($this->urlContinue);?>"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CONTINUE', 'Continue'));?></a>
	</div>
</section>
