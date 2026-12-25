<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our template of terms and conditions: the usual sections, with the store's details filled in. The store's adviser checks it.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_terms.php) to start from your own wording; a part
 * legaltemplate_<key> for another text adds a template for that one (ConfigboxSetupLegalTexts::getTemplateHtml()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
?>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_TERMS_SCOPE', 'Who we are and what these terms cover');?></h3>
<p><?php echo hsc(sprintf(KText::_('SETUP_LEGAL_TPL_TERMS_SCOPE_TEXT', 'These terms apply to every order placed with %1$s, %2$s.'), $t['storeName'], $t['address']));?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_TERMS_CONTRACT', 'How the contract is made');?></h3>
<p><?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_TERMS_PRICES', 'Prices and payment');?></h3>
<p><?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY', 'Delivery');?></h3>
<p><?php echo $t['deliveryCountries'] !== '' ? hsc(sprintf(KText::_('SETUP_LEGAL_TPL_DELIVERY_TO', 'We deliver to %s.'), $t['deliveryCountries'])) : $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_TERMS_WARRANTY', 'Warranty');?></h3>
<p><?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_TERMS_LAW', 'Law and place of jurisdiction');?></h3>
<p><?php echo $fill;?></p>
