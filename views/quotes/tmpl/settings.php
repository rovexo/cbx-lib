<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How quotes are priced and how long they are valid, where quotes are worked - as a line to read, changed in
 * Settings > Quotes.
 *
 * Uses $this->quotePricingModeLabel, quoteValidityDays, waitingCount, mayOpenSettings, urlSettings.
 *
 * @var $this ConfigboxViewQuotes
 */
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-2 cb-quote-settings-summary">
	<span class="small text-body-secondary flex-grow-1">
		<?php echo KText::_('COMMERCE2_QUOTE_SETTING_PRICING', 'Pricing of new quotes');?>: <span class="cb-quote-pricing-mode"><?php echo hsc($this->quotePricingModeLabel);?></span>
		· <?php echo KText::_('COMMERCE2_QUOTE_SETTING_VALIDITY_LABEL', 'A quote is valid for');?> <span class="cb-quote-validity-days"><?php echo (int) $this->quoteValidityDays;?></span> <?php echo KText::_('COMMERCE2_UNIT_DAYS', 'days');?>
		<?php if ($this->waitingCount) { ?>
			· <strong class="cb-quotes-waiting text-warning-emphasis"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTES_PRICE_REQUESTED_COUNT', 'Price requested: %s'), (int) $this->waitingCount));?></strong>
		<?php } ?>
	</span>
	<?php if ($this->mayOpenSettings) { ?>
	<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-quote-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
	<?php } ?>
</div>
