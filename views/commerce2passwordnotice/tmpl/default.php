<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Passwordnotice */
?>
<div class="cb-content commerce2-password-notice" role="status">
	<p class="commerce2-password-notice-text"><?php echo KText::_('COMMERCE2_PASSWORD_NOTICE', 'Choose a password so that you can sign in any time.');?></p>
	<a class="cb-btn cb-btn-outline commerce2-password-notice-button" rel="nofollow" href="<?php echo hsc($this->urlChoose);?>"><?php echo KText::_('COMMERCE2_PASSWORD_NOTICE_BUTTON', 'Choose a password');?></a>
</div>
