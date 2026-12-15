<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

require(__DIR__.'/lists.php');

$isFiltered = ($this->filters['q'] !== '' || $this->filters['status'] !== '');
?>

<section class="c2p-card commerce2-customer-orders">
	<?php // Nothing to search in: no search.
	if ($this->orders || $isFiltered) { $renderFilters('orders', $this->orderStatusLabels); } ?>
	<?php if ($this->orders) {
		$renderOrders();
		$renderPaging();
	} elseif ($isFiltered) { ?>
		<p class="c2p-empty commerce2-customer-orders-empty">
			<?php echo KText::_('COMMERCE2_CUSTOMER_NO_ORDERS_FILTERED', 'No order matches your search.');?>
			<a href="<?php echo $this->tabUrls['orders'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_SHOW_ALL', 'Show all');?></a>
		</p>
	<?php } else {
		$renderEmpty('commerce2-customer-orders-empty', KText::_('COMMERCE2_CUSTOMER_NO_ORDERS', 'No orders yet. Accept a quote, or order from the cart - your orders then show here.'));
	} ?>
</section>
