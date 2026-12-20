<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The quotes tab: the filter bar (list_filters.php) and the quotes (list_quotes.php).
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>

<section class="cb-card c2p-card commerce2-partner-quotes">
	<?php $this->filterBar = $this->getDocumentFilterBar('quotes'); $this->renderView('list_filters'); ?>
	<?php if ($this->quotes) { $this->renderView('list_quotes'); $this->renderPartOf('commerce2customer', 'list_paging'); } else { ?>
		<p class="c2p-empty commerce2-partner-quotes-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_QUOTES_FILTERED', 'No quotes to show.');?></p>
	<?php } ?>
</section>
