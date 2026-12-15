<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminpostinstall */
?>
<div class="wrapper-all-done cube-step" data-step="6">

	<h2><?php echo KText::_('POST_INSTALL_ALL_DONE_HEADING');?></h2>
	<p class="all-done-text"><?php echo KText::_('POST_INSTALL_ALL_DONE_TEXT');?></p>
	<p class="all-done-text"><?php echo KText::_('POST_INSTALL_ASSISTANT_TEXT', 'Next, the setup assistant asks what your store will use - quotes, sales partners, company accounts, the AI assistant and more - and takes you through what each of them needs.');?></p>

	<div class="buttons">
		<?php // The first steps go on into the setup assistant (ConfigboxSetupAssistant); the dashboard stays one click away. ?>
		<button type="button" class="btn btn-primary float-end trigger-finish-postinstall" data-url="<?php echo hsc($this->urlAssistant);?>"><?php echo KText::_('POST_INSTALL_BTN_ASSISTANT', 'Continue with the setup assistant');?></button>
		<button type="button" class="btn btn-outline-secondary float-end me-2 trigger-finish-postinstall"><?php echo KText::_('POST_INSTALL_BTN_FINISH');?></button>
	</div>

</div>
