<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Under the quotes and orders tabs' list, in the customer area and the partner area (which renders it with
 * renderPartOf('commerce2customer', 'list_paging')): how many are shown of how many, and "Show more", which adds the
 * next ones (configbox/storefrontarea::initListMoreEach puts them under the list without a page load; without the
 * script the link opens the longer list at the first new row).
 *
 * Reads $this->paging: total, shown, urlMore ('' where all are shown).
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2Partner
 */
if ((int) $this->paging['total'] === 0) {
	return;
}
?>
<div class="c2p-list-more">
	<p class="cb-hint c2p-list-count"><?php echo hsc(sprintf(KText::_('COMMERCE2_LIST_SHOWING', 'Showing %s of %s'), (int) $this->paging['shown'], (int) $this->paging['total']));?></p>
	<?php if ($this->paging['urlMore'] !== '') { ?>
		<a class="cb-btn cb-btn-outline c2p-list-more-btn" href="<?php echo hsc($this->paging['urlMore']);?>">
			<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_LIST_SHOW_MORE', 'Show more');?></span>
			<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_LIST_LOADING', 'Loading…'));?>"></span>
		</a>
	<?php } ?>
</div>
<?php // What the script announces once it added rows ?>
<p class="visually-hidden c2p-list-more-status" role="status"></p>
