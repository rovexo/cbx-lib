<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Customer\Views\WelcomeView
 */
$isStaff = $this->mayDo !== '';
?>
<p class="cb-notice cb-welcome-made" role="status"><strong><?php echo hsc(KText::_('WELCOME_ACCOUNT_MADE', 'Your account is made.'));?></strong>
	<?php if (in_array('authenticator', $this->isOn, true)) { echo hsc(KText::_('WELCOME_APP_ON', 'The authenticator app is on.')); } ?>
	<?php if (in_array('passkey', $this->isOn, true)) { echo hsc(KText::_('WELCOME_PASSKEY_ON', 'The passkey is set up.')); } ?></p>
<?php if ($isStaff) { ?>
	<h2><?php echo hsc(KText::_('WELCOME_MAY_DO', 'What you may do'));?></h2>
	<p><?php echo hsc($this->mayDo);?></p>
	<?php if ($this->invitation->inviterName !== '') { ?><p><?php echo hsc(sprintf(KText::_('WELCOME_ASK', 'For anything else, ask %s.'), $this->invitation->inviterName));?></p><?php } ?>
<?php } ?>
<p><?php echo hsc($this->getSignInText());?></p>
<p class="c2p-actions"><a class="cb-btn cb-btn-primary cb-welcome-start" href="<?php echo hsc($this->urlStart);?>"><?php echo hsc($this->worksInBackOffice ? KText::_('WELCOME_OPEN_OFFICE', 'Open the back office') : ($isStaff ? KText::_('WELCOME_OPEN_APPROVALS', 'Open Approvals') : KText::_('ACCOUNT_SECURITY_CONTINUE', 'Continue')));?></a></p>
<p class="c2p-muted"><?php echo hsc(KText::_('WELCOME_CHANGE_LATER', 'You can change your password and how you sign in later in your account.'));?></p>
