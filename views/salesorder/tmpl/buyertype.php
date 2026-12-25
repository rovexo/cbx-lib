<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Bought as" (ConfigboxBuyerType): a private person or a company, frozen when the order was made, with where it came from; "Not recorded" with the old guess for an order from before the feature, and "Correct" with a required reason.
 * The panel itself is ConfigboxViewAdminbuyertype (override templates/adminbuyertype/default.php to change it everywhere,
 * or this part to change it here only).
 *
 * Uses $this->buyerTypeHtml, in a box of its own like the page's other sections (cb-doc-box).
 *
 * @var $this ConfigboxViewSalesOrder
 */
if ($this->buyerTypeHtml === '') {
	return;
}
?>
<section class="cb-doc-box mb-3 cb-order-buyer-type">
	<h3 class="cb-doc-heading"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_SECTION', 'Buyer'));?></h3>
	<?php echo $this->buyerTypeHtml;?>
</section>
