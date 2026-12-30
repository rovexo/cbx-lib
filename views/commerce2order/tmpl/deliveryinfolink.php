<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * "Delivery information" on the order page of an order that carries a delivery: the link to the store's own page
 * about delivery costs, destinations and times ($this->urlDeliveryInfo - the text "Delivery information" of Store
 * information). Beside "Invoice (PDF)" where the order has documents (part 'documents'), else under the method in the
 * card "Delivery" (part 'delivery'). Nothing where the store wrote no such text. Marked by its colour and the icon,
 * so it has no line under it at rest (.cb-link).
 */
if ($this->urlDeliveryInfo === '') {
	return;
}
?>
<a class="cb-link cb-link-accent cbx-order-delivery-info" href="<?php echo hsc($this->urlDeliveryInfo);?>" target="_blank" rel="noopener"><?php echo ConfigboxStorefrontIconHelper::get('external');?><?php echo hsc(KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information'));?></a>
