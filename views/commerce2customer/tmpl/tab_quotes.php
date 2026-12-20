<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

$isFiltered = ($this->filters['q'] !== '' || $this->filters['status'] !== '');
?>

<section class="cb-card c2p-card commerce2-customer-quotes">
	<?php // Nothing to search in: no search.
	if ($this->quotes || $isFiltered) { $this->listTab = 'quotes'; $this->listStatuses = $this->quoteStatusLabels; $this->renderView('list_filters'); } ?>
	<?php if ($this->quotes) {
		$this->renderView('list_quotes');
		$this->renderView('list_paging');
	} elseif ($isFiltered) { ?>
		<p class="c2p-empty commerce2-customer-quotes-empty">
			<?php echo KText::_('COMMERCE2_CUSTOMER_NO_QUOTES_FILTERED', 'No quote matches your search.');?>
			<a href="<?php echo $this->tabUrls['quotes'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_SHOW_ALL', 'Show all');?></a>
		</p>
	<?php } else {
		$this->emptyClass = 'commerce2-customer-quotes-empty'; $this->emptyText = KText::_('COMMERCE2_CUSTOMER_NO_QUOTES', 'No quotes yet. Configure a product, put it in the cart and ask for a quote there - it then shows here, with its PDF.'); $this->renderView('list_empty');
	} ?>
</section>
