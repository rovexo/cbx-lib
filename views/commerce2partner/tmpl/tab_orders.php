<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The orders tab: the filter bar (list_filters.php) and the orders (list_orders.php).
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>

<section class="cb-card c2p-card commerce2-partner-orders">
	<?php $this->filterBar = $this->getDocumentFilterBar('orders'); $this->renderView('list_filters'); ?>
	<?php if (!$this->orders) { ?>
		<p class="c2p-empty commerce2-partner-orders-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_ORDERS', 'No orders to show.');?></p>
	<?php } else { ?>
		<?php $this->renderView('list_orders'); ?>
		<?php $this->renderPartOf('commerce2customer', 'list_paging'); ?>
	<?php } ?>
</section>
