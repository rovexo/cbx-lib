<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Set up the sign-in again after a reset: the password first. Sent to the address of the link.
 *
 * @var $this \Rovexo\CbxCore\Customer\Views\SignInLinkView
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<section class="cb-card c2p-card cb-welcome-card cb-signin-link">
		<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		<?php if ($this->request) { ?>
			<p><?php echo hsc(sprintf(KText::_('SIGNIN_LINK_TEXT', '%1$s has reset your sign-in, %2$s. Your old passkeys, the app and the backup codes no longer work.'), $this->request->resetByName, $this->name));?></p>
			<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-form cb-invitation-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="c2p-field is-required<?php echo ($this->error !== '') ? ' is-invalid' : '';?>">
					<label for="cb-signin-link-password"><?php echo hsc(KText::_('SIGNIN_LINK_PASSWORD', 'Your password'));?></label>
					<input type="password" id="cb-signin-link-password" name="password" autocomplete="current-password" required="required" aria-describedby="cb-signin-link-hint" />
					<?php if ($this->error !== '') { ?><div class="c2p-field-error" role="alert"><?php echo hsc($this->error);?></div><?php } ?>
					<p class="cb-hint" id="cb-signin-link-hint"><?php echo hsc(KText::_('SIGNIN_LINK_HINT', 'The link alone is not enough.'));?></p>
				</div>
				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary cb-invitation-submit"><span class="cb-btn-label-idle"><?php echo hsc(KText::_('SIGNIN_LINK_CONTINUE', 'Continue'));?></span><span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>"></span></button>
				</div>
			</form>
			<p class="c2p-muted"><?php echo hsc(KText::_('SIGNIN_LINK_NEXT', 'Next you make a new passkey or set up the app, and get new backup codes.'));?></p>
			<p class="c2p-muted"><?php echo hsc(sprintf(KText::_('SIGNIN_LINK_NOT_YOU', 'You did not ask for this? Do not go on, and tell %s.'), $this->storeName));?></p>
		<?php } else { ?>
			<p><?php echo hsc(($this->error !== '') ? $this->error : $this->getDeadText());?></p>
			<a class="cb-btn cb-btn-primary" href="<?php echo hsc($this->urlSignIn);?>"><?php echo hsc(KText::_('SIGNIN_LINK_TO_SIGN_IN', 'Sign in'));?></a>
		<?php } ?>
	</section>
</div>
