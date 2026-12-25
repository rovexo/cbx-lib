<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a quote with released prices comes to: the sales partner's earnings and the totals, or why there are none yet.
 *
 * Uses $this->quote, awaitsRelease, releaseLocked, partnerEarnings.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
?>
<?php if ($this->releaseLocked) { ?>
	<div class="alert alert-secondary py-2 px-3 mt-3 mb-0 cb-quote-release-locked" role="note">
		<?php echo KText::_('COMMERCE2_QUOTE_RELEASE_LOCKED', 'This quote waits for its prices. The customer sees none until they are released.');?>
		<?php echo hsc(ConfigboxCommerce2ManagerScope::getLockedHint());?>
	</div>
<?php } elseif (!$this->awaitsRelease && $quote['pricesReleased']) { ?>
	<div class="cb-doc-amounts">
		<?php if (!empty($this->partnerEarnings)) { ?>
			<?php echo ConfigboxCommerceHelper::getAmountRowsHtml(ConfigboxCommerceHelper::getEarningsRows($this->partnerEarnings), $this->partnerEarnings['currency'], 'cb-quote-partner-earnings');?>
		<?php } ?>
		<div>
			<?php echo ConfigboxCommerceHelper::getAmountRowsHtml(ConfigboxCommerceHelper::getTotalsRows($quote['totals'], 'cb-quote'), $quote['currency'], 'cb-quote-totals');?>
			<?php echo ConfigboxCommerceHelper::getTaxTreatmentHtml(ConfigboxTaxTreatment::forQuote((int) $quote['quoteId']), 'cb-quote-tax-treatment', $quote['totals']);?>
		</div>
	</div>
<?php } ?>
