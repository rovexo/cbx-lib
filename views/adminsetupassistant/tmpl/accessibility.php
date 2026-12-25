<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The accessibility step: nothing to set - what CBX does, and what is left to the store.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="cb-sa-a11y-lists">
	<section>
		<h3 class="cb-sa-result-heading"><?php echo KText::_('SETUP_ASSISTANT_A11Y_CBX_TITLE', 'What CBX does');?></h3>
		<ul>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_CBX_SKIP', 'A “Skip to main content” link and a visible focus on everything you can press');?></li>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_CBX_ERRORS', 'One clear list of what is missing when an order cannot be placed');?></li>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_CBX_DIALOGS', 'Dialogs give the focus back where it was');?></li>
		</ul>
	</section>
	<section>
		<h3 class="cb-sa-result-heading"><?php echo KText::_('SETUP_ASSISTANT_A11Y_YOU_TITLE', 'What you do');?></h3>
		<ul>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_YOU_IMAGES', 'Describe your pictures (answer images, product photos)');?></li>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_YOU_COLOURS', 'Keep your colours readable – check custom.css');?></li>
			<li><?php echo KText::_('SETUP_ASSISTANT_A11Y_YOU_STATEMENT', 'Publish an accessibility statement');?></li>
		</ul>
	</section>
</div>
