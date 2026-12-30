<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * "Delivery information" under the delivery methods: the link to the store's own page about delivery costs,
 * destinations and times ($this->urlDeliveryInfo - the text "Delivery information" of Store information, view
 * deliveryinfo). It opens in a new tab, so the checkout stays as it is. Nothing where the store wrote no such text.
 * Marked by its colour and the icon, so it has no line under it at rest; the line comes with the pointer and the
 * keyboard's focus (.cb-link).
 */
if ($this->urlDeliveryInfo === '') {
	return;
}
?>
<a class="cb-link cb-link-accent cbx-delivery-info" href="<?php echo hsc($this->urlDeliveryInfo);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information'));?><?php echo ConfigboxStorefrontIconHelper::get('external');?></a>
