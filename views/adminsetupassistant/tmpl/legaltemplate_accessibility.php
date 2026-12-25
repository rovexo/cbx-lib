<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our template of an accessibility statement: what CBX does already, and the places to fill in for the store.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_accessibility.php) to start from your own wording; a part
 * legaltemplate_<key> for another text adds a template for that one (ConfigboxSetupLegalTexts::getTemplateHtml()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
?>
<h3><?php echo hsc(sprintf(KText::_('SETUP_LEGAL_TPL_A11Y_HEADING', 'Accessibility of %s'), $t['storeName']));?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_INTRO', 'We want everybody to be able to configure and order our products. This statement says how accessible our shop is.');?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_DONE', 'What the shop does');?></h3>
<ul>
	<li><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_KEYBOARD', 'Everything can be used with the keyboard, with a visible focus and a “Skip to main content” link.');?></li>
	<li><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_ERRORS', 'When an order cannot be placed yet, one list says what is missing.');?></li>
	<li><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_DIALOGS', 'Dialogs give the focus back where it was when they close.');?></li>
</ul>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_NOT_YET', 'What is not accessible yet');?></h3>
<p><?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_CONTACT', 'Tell us about a barrier');?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_CONTACT_TEXT', 'If something stops you, write to us and we answer within two weeks:');?> <?php echo $t['email'] !== '' ? hsc($t['email']) : $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_AUTHORITY', 'If our answer does not help');?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_AUTHORITY_TEXT', 'You can turn to the authority that checks accessibility in our country:');?> <?php echo $fill;?></p>
<p><?php echo KText::_('SETUP_LEGAL_TPL_A11Y_DATE', 'This statement was written on');?> <?php echo $fill;?></p>
