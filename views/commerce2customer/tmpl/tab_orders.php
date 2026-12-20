<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

$isFiltered = ($this->filters['q'] !== '' || $this->filters['status'] !== '');
?>

<section class="cb-card c2p-card commerce2-customer-orders">
	<?php // Nothing to search in: no search.
	if ($this->orders || $isFiltered) { $this->listTab = 'orders'; $this->listStatuses = $this->orderStatusLabels; $this->renderView('list_filters'); } ?>
	<?php if ($this->orders) {
		$this->renderView('list_orders');
		$this->renderView('list_paging');
	} elseif ($isFiltered) { ?>
		<p class="c2p-empty commerce2-customer-orders-empty">
			<?php echo KText::_('COMMERCE2_CUSTOMER_NO_ORDERS_FILTERED', 'No order matches your search.');?>
			<a href="<?php echo $this->tabUrls['orders'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_SHOW_ALL', 'Show all');?></a>
		</p>
	<?php } else {
		$this->emptyClass = 'commerce2-customer-orders-empty'; $this->emptyText = KText::_('COMMERCE2_CUSTOMER_NO_ORDERS', 'No orders yet. Accept a quote, or order from the cart - your orders then show here.'); $this->renderView('list_empty');
	} ?>
</section>
