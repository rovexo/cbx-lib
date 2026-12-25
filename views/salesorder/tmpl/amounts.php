<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a Commerce order comes to, below its lines: its totals with the tax per frozen rate, and what the sales
 * partner earns on it.
 *
 * Uses $this->orderRow, totals, earnings, partnerName.
 *
 * @var $this ConfigboxViewSalesOrder
 */
?>
<div class="cb-doc-amounts mt-3 cb-doc-summary">
	<?php if ($this->earnings) { ?>
		<div class="cb-order-partner-earnings">
			<?php echo ConfigboxCommerceHelper::getAmountRowsHtml(ConfigboxCommerceHelper::getEarningsRows($this->earnings), $this->earnings['currency'], 'cb-order-earnings');?>
		</div>
	<?php } ?>
	<div class="cb-order-taxes">
		<?php echo ConfigboxCommerceHelper::getAmountRowsHtml(ConfigboxCommerceHelper::getTotalsRows($this->totals, 'cb-order'), $this->orderRow->currency, 'cb-order-totals');?>
		<?php echo ConfigboxCommerceHelper::getTaxTreatmentHtml(ConfigboxTaxTreatment::forSalesOrder((int) $this->orderRow->id), 'cb-order-tax-treatment', $this->totals);?>
	</div>
</div>
