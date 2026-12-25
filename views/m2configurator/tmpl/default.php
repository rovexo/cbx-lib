<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewM2configurator */
?>
<div <?php echo $this->getViewAttributes();?>
		data-magento-option-id="<?php echo intval($this->magentoOptionId);?>"
		data-not-loaded-text="<?php echo hsc(KText::_('CONFIGURATOR_NOT_CARTED_NOT_LOADED', 'The product was not added to the cart because the page has not finished loading. Please try again in a moment or reload the page.'));?>"
		data-tax-rate="<?php echo hsc($this->taxRate);?>"
		data-total-announcement="<?php echo hsc(KText::_('PRICEBAR_TOTAL_ANNOUNCEMENT', 'New total: %s'));?>"
		data-config-info="<?php echo hsc(json_encode($this->configInfo));?>">

</div>