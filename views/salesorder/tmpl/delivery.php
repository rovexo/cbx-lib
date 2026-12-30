<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How the order goes to the customer: the delivery method chosen in the Commerce checkout, as the order froze it
 * (its delivery line - Rovexo\CbxCore\Sales\Delivery): method, carrier, where it goes or where it is picked up, the
 * order's weight, the cost net and with tax, the note the buyer saw. Nothing for an order without a delivery line.
 *
 * Uses $this->deliveryFacts (ConfigboxViewSalesOrder::getDeliveryFacts()); an observer adds facts of its own to the
 * box 'delivery' (ConfigboxCommerceHelper::getDocumentFactsHtml()).
 *
 * @var $this ConfigboxViewSalesOrder
 */
if (!$this->deliveryFacts) {
	return;
}
?>
<section class="cb-doc-box mb-3 cb-order-delivery">
	<h3 class="cb-doc-heading"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></h3>
	<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'delivery', $this->deliveryFacts, $this->orderRow);?>
</section>
