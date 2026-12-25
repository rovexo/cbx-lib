<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our template of a privacy notice: the usual sections, with the store's details filled in. The store's adviser checks it.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_privacy.php) to start from your own wording; a part
 * legaltemplate_<key> for another text adds a template for that one (ConfigboxSetupLegalTexts::getTemplateHtml()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
?>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_WHO', 'Who is responsible');?></h3>
<p><?php echo hsc(trim($t['storeName'].', '.$t['address'], ', '));?><?php if ($t['email'] !== '') { ?> · <?php echo hsc($t['email']);?><?php } ?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_WHAT', 'What we record, and why');?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_WHAT_TEXT', 'Your name, addresses and contact details to deliver and invoice your order; your configurations to make your product.');?> <?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_HOW_LONG', 'How long we keep it');?></h3>
<p><?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_RIGHTS', 'Your rights');?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_PRIVACY_RIGHTS_TEXT', 'You may ask what we know about you, have it corrected or deleted, and complain to the data protection authority.');?></p>
