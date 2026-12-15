<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

require(__DIR__.'/lists.php');

$isFiltered = ($this->filters['q'] !== '' || $this->filters['status'] !== '');
?>

<section class="c2p-card commerce2-customer-quotes">
	<?php // Nothing to search in: no search.
	if ($this->quotes || $isFiltered) { $renderFilters('quotes', $this->quoteStatusLabels); } ?>
	<?php if ($this->quotes) {
		$renderQuotes();
		$renderPaging();
	} elseif ($isFiltered) { ?>
		<p class="c2p-empty commerce2-customer-quotes-empty">
			<?php echo KText::_('COMMERCE2_CUSTOMER_NO_QUOTES_FILTERED', 'No quote matches your search.');?>
			<a href="<?php echo $this->tabUrls['quotes'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_SHOW_ALL', 'Show all');?></a>
		</p>
	<?php } else {
		$renderEmpty('commerce2-customer-quotes-empty', KText::_('COMMERCE2_CUSTOMER_NO_QUOTES', 'No quotes yet. Configure a product, put it in the cart and ask for a quote there - it then shows here, with its PDF.'));
	} ?>
</section>
