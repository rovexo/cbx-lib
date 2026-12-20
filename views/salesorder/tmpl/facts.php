<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The boxes of facts of a Commerce order in the back office: the customer, the addresses, the sales partner, the
 * dates. All from the order's frozen rows. A line more in a box needs no override: the event
 * onConfigboxGetDocumentFacts adds it ($document 'salesorder', $box customer, billing, shipping, partner, dates).
 *
 * Uses $this->order, orderRow, customerFacts, billingLines, shippingLines, partnerFacts, dateFacts.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$customerHtml = ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'customer', $this->customerFacts, $this->orderRow);
$sameAddress = ($this->billingLines === $this->shippingLines);
// The address as on an envelope; facts an observer adds go below it.
$addressHtml = function($box, array $lines) {
	$html = $lines ? '<address class="cb-doc-address cb-order-address-'.$box.'">'.hsc(implode("\n", $lines)).'</address>' : '<div class="text-body-secondary">—</div>';
	return $html.ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', $box, array(), $this->orderRow);
};
?>
<div class="cb-doc-boxes mb-3 cb-order-parties">
	<section class="cb-doc-box cb-order-customer-details">
		<h3 class="cb-doc-heading"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></h3>
		<?php if ($customerHtml !== '') { ?>
			<?php echo $customerHtml;?>
		<?php } elseif (!empty($this->order['customerUndisclosed'])) { ?>
			<div class="text-body-secondary cb-order-customer-undisclosed"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_UNDISCLOSED', 'Not disclosed by the sales partner');?></div>
		<?php } else { ?>
			<div class="text-body-secondary">—</div>
		<?php } ?>
	</section>
	<section class="cb-doc-box cb-order-addresses">
		<h3 class="cb-doc-heading"><?php echo $sameAddress ? KText::_('ORDER_ADDRESS_BOTH', 'Billing and delivery address') : KText::_('QUOTE_FACT_BILLING_ADDRESS', 'Billing address');?></h3>
		<?php echo $addressHtml('billing', $this->billingLines);?>
		<?php if (!$sameAddress) { ?>
			<h3 class="cb-doc-heading mt-3"><?php echo KText::_('COMMERCE2_DOC_LABEL_SHIPPING_ADDRESS', 'Delivery address');?></h3>
			<?php echo $addressHtml('shipping', $this->shippingLines);?>
		<?php } ?>
	</section>
	<div class="cb-doc-box-stack">
		<?php if ($this->partnerFacts) { ?>
			<section class="cb-doc-box cb-order-partner-details">
				<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_FACT_PARTNER', 'Sales partner');?></h3>
				<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'partner', $this->partnerFacts, $this->orderRow);?>
			</section>
		<?php } ?>
		<section class="cb-doc-box cb-order-dates">
			<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_DATES', 'Dates');?></h3>
			<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'dates', $this->dateFacts, $this->orderRow);?>
		</section>
	</div>
</div>
