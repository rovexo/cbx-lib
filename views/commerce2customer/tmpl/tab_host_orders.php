<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The Orders tab with the host's own orders (Customer\AccountOrders): search, status, the list and "Show more".
 * Reads $this->hostOrders, $this->hostOrderStatusLabels, $this->filters and $this->tabUrls.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
$isFiltered = ($this->filters['q'] !== '' || $this->filters['status'] !== '');
?>
<section class="cb-card c2p-card commerce2-customer-orders commerce2-customer-host-orders">
	<?php if ($this->hostOrders || $isFiltered) { $this->listTab = 'orders'; $this->listStatuses = $this->hostOrderStatusLabels; $this->renderView('list_filters'); } ?>
	<?php if ($this->hostOrders) {
		$this->renderView('list_host_orders');
		$this->renderView('list_paging');
	} elseif ($isFiltered) { ?>
		<p class="c2p-empty commerce2-customer-orders-empty">
			<?php echo KText::_('COMMERCE2_CUSTOMER_NO_ORDERS_FILTERED', 'No order matches your search.');?>
			<a href="<?php echo $this->tabUrls['orders'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_SHOW_ALL', 'Show all');?></a>
		</p>
	<?php } else {
		$this->emptyClass = 'commerce2-customer-orders-empty'; $this->emptyText = KText::_('COMMERCE2_CUSTOMER_NO_HOST_ORDERS', 'No orders yet. The orders you and your colleagues place in the shop show here.'); $this->renderView('list_empty');
	} ?>
</section>
