<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our outline for the delivery information: the headings to fill in, with the store's delivery countries.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_deliveryinfo.php) to start from your own wording; a part
 * legaltemplate_<key> for another text adds a template for that one (ConfigboxSetupLegalTexts::getTemplateHtml()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
?>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY', 'Delivery');?></h3>
<p><?php echo $t['deliveryCountries'] !== '' ? hsc(sprintf(KText::_('SETUP_LEGAL_TPL_DELIVERY_TO', 'We deliver to %s.'), $t['deliveryCountries'])) : $fill;?> <?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY_TIME', 'Delivery takes');?> <?php echo $fill;?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY_COSTS', 'Delivery costs');?></h3>
<p><?php echo $fill;?> <?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY_COSTS_CART', 'The costs are shown in the cart before you order.');?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_DELIVERY_DAMAGE', 'Damage in transit');?></h3>
<p><?php echo $fill;?></p>
