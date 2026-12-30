<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

?>

<?php // On a phone the head with its "Configure a product" folds away (portal_head.php): the Overview starts with it. ?>
<?php if ($this->urlProducts !== '') { ?>
	<p class="c2p-phone-action"><a class="cb-btn cb-btn-primary c2p-new-quote-phone commerce2-customer-configure-phone" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a></p>
<?php } ?>

<section class="c2p-tiles c2p-tiles-even commerce2-customer-overview">
	<a class="c2p-tile" href="<?php echo $this->tabUrls['quotes'];?>">
		<span class="c2p-tile-figure commerce2-customer-stat-open-quotes"><?php echo (int) $this->stats['openQuotes'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_OPEN_QUOTES', 'Open quotes');?></span>
	</a>
	<a class="c2p-tile" href="<?php echo $this->tabUrls['orders'];?>">
		<span class="c2p-tile-figure commerce2-customer-stat-orders"><?php echo (int) $this->stats['orders'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders');?></span>
	</a>
	<?php if ($this->membership) { ?>
		<a class="c2p-tile<?php echo $this->stats['approvals'] ? ' is-waiting' : '';?>" href="<?php echo $this->tabUrls['approvals'];?>">
			<span class="c2p-tile-figure commerce2-customer-stat-approvals"><?php echo (int) $this->stats['approvals'];?></span>
			<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_CUSTOMER_STAT_APPROVALS', 'Waiting for your approval');?></span>
		</a>
	<?php } ?>
	<?php $this->renderView('currency_tile'); ?>
	<a class="c2p-tile" href="<?php echo $this->tabUrls['addresses'];?>">
		<span class="c2p-tile-figure commerce2-customer-stat-addresses"><?php echo (int) $this->stats['addresses'];?></span>
		<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_CUSTOMER_TAB_ADDRESSES', 'Addresses');?></span>
	</a>
	<?php if ($this->membership) { ?>
		<a class="c2p-tile" href="<?php echo $this->tabUrls['company'];?>">
			<span class="c2p-tile-figure commerce2-customer-stat-people"><?php echo (int) $this->stats['people'];?></span>
			<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_CUSTOMER_STAT_PEOPLE', 'People in your company');?></span>
		</a>
	<?php } elseif (isset($this->tabUrls['company'])) { ?>
		<a class="c2p-tile c2p-tile-hint commerce2-customer-company-teaser" href="<?php echo $this->tabUrls['company'];?>">
			<span class="c2p-tile-title"><?php echo ($this->companyState === 'pending') ? KText::_('COMMERCE2_COMPANY_TITLE', 'Company account') : KText::_('COMMERCE2_CUSTOMER_TEASER_TITLE', 'Ordering for a company?');?></span>
			<span class="c2p-tile-label"><?php echo ($this->companyState === 'pending')
				? KText::_('COMMERCE2_CUSTOMER_TEASER_PENDING', 'We get back to you by e-mail. See your request.')
				: ($this->onRequest
					? KText::_('COMMERCE2_CUSTOMER_TEASER_REQUEST', 'Request a company account and order together with your colleagues.')
					: KText::_('COMMERCE2_CUSTOMER_TEASER_OPEN', 'Set up a company account and order together with your colleagues.'));?></span>
		</a>
	<?php } ?>
</section>

<?php // "You buy as": a private person or a company (ConfigboxBuyerType) ?>
<?php $this->renderView('buyertype_card'); ?>

<section class="cb-card c2p-card commerce2-customer-latest-quotes">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_PARTNER_LATEST_QUOTES', 'Latest quotes');?></h2>
		<?php if ($this->quotes) { ?><a class="cb-link" href="<?php echo $this->tabUrls['quotes'];?>"><?php echo KText::_('COMMERCE2_PARTNER_ALL_QUOTES', 'All quotes');?></a><?php } ?>
	</div>
	<?php if ($this->quotes) { $this->renderView('list_quotes'); } else {
		$this->emptyClass = 'commerce2-customer-quotes-empty'; $this->emptyText = KText::_('COMMERCE2_CUSTOMER_NO_QUOTES', 'No quotes yet. Configure a product, put it in the cart and ask for a quote there - it then shows here, with its PDF.'); $this->renderView('list_empty');
	} ?>
</section>

<section class="cb-card c2p-card commerce2-customer-latest-orders">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_CUSTOMER_LATEST_ORDERS', 'Latest orders');?></h2>
		<?php if ($this->orders || $this->hostOrders) { ?><a class="cb-link" href="<?php echo $this->tabUrls['orders'];?>"><?php echo KText::_('COMMERCE2_CUSTOMER_ALL_ORDERS', 'All orders');?></a><?php } ?>
	</div>
	<?php if ($this->hostOrdersShown && $this->hostOrders) { $this->renderView('list_host_orders'); } elseif (!$this->hostOrdersShown && $this->orders) { $this->renderView('list_orders'); } else { ?>
		<p class="c2p-empty commerce2-customer-orders-empty"><?php echo KText::_('COMMERCE2_CUSTOMER_NO_ORDERS', 'No orders yet. Accept a quote, or order from the cart - your orders then show here.');?></p>
	<?php } ?>
</section>
