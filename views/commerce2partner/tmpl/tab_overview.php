<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The overview tab: the figures, the currency tile (commerce2customer/currency_tile.php) and the latest quotes.
 * Reads $this->stats, $this->earnings, $this->rates, $this->currencyTile, $this->quotes, $this->tabUrls.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>

<?php // On a phone the head with its "Configure a product" folds away (portal_head.php): the Overview starts with it. ?>
<?php if ($this->urlProducts !== '') { ?>
	<p class="c2p-phone-action"><a class="cb-btn cb-btn-primary c2p-new-quote-phone" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a></p>
<?php } ?>

<section class="c2p-tiles commerce2-partner-overview<?php echo $this->currencyTile ? ' c2p-tiles-with-currency' : '';?>">
	<a class="c2p-tile" href="<?php echo $this->tabUrls['quotes'];?>">
		<span class="c2p-tile-figure commerce2-partner-stat-open-quotes"><?php echo (int) $this->stats['openQuotes'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_OPEN_QUOTES', 'Open quotes');?></span>
	</a>
	<a class="c2p-tile<?php echo $this->stats['waitingQuotes'] ? ' is-waiting' : '';?>" href="<?php echo $this->tabUrls['quotes'];?>">
		<span class="c2p-tile-figure commerce2-partner-stat-waiting"><?php echo (int) $this->stats['waitingQuotes'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_WAITING', 'Waiting for our prices');?></span>
	</a>
	<a class="c2p-tile" href="<?php echo $this->tabUrls['orders'];?>">
		<span class="c2p-tile-figure commerce2-partner-stat-orders"><?php echo (int) $this->stats['orders'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders');?></span>
	</a>
	<a class="c2p-tile" href="<?php echo $this->tabUrls['customers'];?>">
		<span class="c2p-tile-figure commerce2-partner-stat-customers"><?php echo (int) $this->stats['customers'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_TAB_CUSTOMERS', 'Customers');?></span>
	</a>
	<?php if ($this->currencyTile) {
		$this->renderPartOf('commerce2customer', 'currency_tile');
	} ?>
	<div class="c2p-tile c2p-tile-earnings">
		<span class="c2p-tile-figure commerce2-partner-stat-earned"><?php echo cbdocprice($this->earnings['total']);?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_EARNED', 'Earned on your orders');?></span>
		<?php if ((float) $this->earnings['deducted'] > 0) { ?><span class="c2p-tile-note commerce2-partner-stat-deducted"><?php echo hsc(sprintf(KText::_('PARTNER_DEDUCTED_TOTAL', '%s already deducted after refunds'), cbdocprice($this->earnings['deducted'])));?></span><?php } ?>
		<span class="c2p-tile-note"><?php echo hsc($this->formatPercent($this->rates['commissionPercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_COMMISSION', 'commission');?> · <?php echo hsc($this->formatPercent($this->rates['overagePercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_OVERAGE', 'of the overage');?></span>
	</div>
</section>

<section class="cb-card c2p-card">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_PARTNER_LATEST_QUOTES', 'Latest quotes');?></h2>
		<a class="cb-link" href="<?php echo $this->tabUrls['quotes'];?>"><?php echo KText::_('COMMERCE2_PARTNER_ALL_QUOTES', 'All quotes');?></a>
	</div>
	<?php if ($this->quotes) { $this->renderView('list_quotes'); } else { ?>
		<p class="c2p-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_QUOTES', 'No quotes yet. Configure a product, put it in the cart and choose the customer it is for.');?></p>
	<?php } ?>
</section>
