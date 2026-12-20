<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The price bar at the bottom of the viewport: the price (net with the gross beside it for a
 * business customer, gross for a consumer) and the dispatch time, then the finish buttons. Three store
 * switches (Settings > Configurator) change it: $priceBarSticky (off: .cb-pricebar-inflow, in the page
 * after the questions), $showBarSecondLine (the gross amount beside a net price, .cb-pricebar-second-amount;
 * the tax statement and the dispatch time stay) and $showSummaryLink ("View selections" on a phone). The finish buttons are placed, not built (ConfigboxViewFinishbuttons).
 * On a phone, before the last page, Next takes the finishing buttons'
 * place; on the last page "Add to a quote" stands under the questions (navigation.php), so the bar
 * keeps one row. The figures carry the overview's classes inside .pricing-regular, so configurator.js
 * (blockPricing.updatePricing) keeps them current; while a selection is on its way the bar is
 * .is-busy (configurator.initPriceBar).
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
$total = $this->pricingView->pricing['total'];
?>
<?php // Sticky (the default): it owns the bottom of the screen, so it declares itself an obstruction there (the advisor button docks in it on a phone). In the page flow it is neither. ?>
<div class="cb-pricebar<?php echo $this->priceBarSticky ? '' : ' cb-pricebar-inflow';?>"<?php echo $this->priceBarSticky ? ' data-cb-obstruction="bottom"' : '';?>>
	<div class="cb-pricebar-inner">

		<?php // data-total-announcement: what a screen reader hears when a choice changed the total, %s is the amount (configurator.blockPricing.announceTotal) ?>
		<div class="cb-pricebar-price pricing-regular"<?php if ($this->showBarPrices) { ?> data-total-announcement="<?php echo hsc(KText::_('PRICEBAR_TOTAL_ANNOUNCEMENT', 'New total: %s').', '.($this->showNetPrices ? KText::_('PRICEBAR_NET', 'net') : KText::_('PRICEBAR_INCL_TAX', 'incl. tax')));?>"<?php } ?>>
			<?php if ($this->showBarPrices) { ?>
				<?php if ($this->showNetPrices) { ?>
					<span class="cb-pricebar-amount pricing-total-net"><?php echo cbprice($total['priceNet']);?></span>
					<span class="cb-pricebar-status">
						<span class="cb-pricebar-meta"><?php echo hsc(KText::_('PRICEBAR_NET', 'net'));?><?php if ($this->showBarSecondLine) { ?><span class="cb-pricebar-second-amount"> · <?php echo sprintf(KText::_('PRICEBAR_GROSS_AMOUNT', '%s incl. tax'), '<span class="pricing-total-gross">'.cbprice($total['priceGross']).'</span>');?></span><?php } ?><?php echo ($this->dispatchText) ? ' · '.hsc($this->dispatchText) : '';?></span>
				<?php } else { ?>
					<span class="cb-pricebar-amount pricing-total-gross"><?php echo cbprice($total['priceGross']);?></span>
					<span class="cb-pricebar-status">
						<span class="cb-pricebar-meta"><?php echo hsc(KText::_('PRICEBAR_INCL_TAX', 'incl. tax'));?><?php echo ($this->dispatchText) ? ' · '.hsc($this->dispatchText) : '';?></span>
				<?php } ?>
					<span class="cb-pricebar-busy"><?php echo hsc(KText::_('PRICEBAR_UPDATING', 'Updating price…'));?></span>
					</span>
			<?php } elseif ($this->pricingView->showPricesOnRequest) { ?>
				<span class="cb-pricebar-meta"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></span>
			<?php } ?>
			<?php // A phone's one line under the price: "net · View selections". The link scrolls in place (configurator.initPriceBar); its href names the page, as a host page with a <base> sends a bare #fragment elsewhere. It is left out when the page layout hides the overview on a phone. ?>
			<span class="cb-pricebar-phone-line">
				<?php if ($this->showBarPrices) { ?>
					<span><?php echo hsc($this->showNetPrices ? KText::_('PRICEBAR_NET', 'net') : KText::_('PRICEBAR_INCL_TAX', 'incl. tax'));?></span>
				<?php } ?>
				<?php if ($this->showBarPrices && $this->showSummaryLink) { ?>
					<span aria-hidden="true">·</span>
				<?php } ?>
				<?php if ($this->showSummaryLink) { ?>
					<a class="cb-pricebar-summary-link" href="<?php echo $this->page->url;?>#cb-configurator-summary"><?php echo hsc(KText::_('PRICEBAR_VIEW_SELECTIONS', 'View selections'));?></a>
				<?php } ?>
			</span>
		</div>

		<div class="cb-pricebar-actions">

			<?php if ($this->showFinishButton) { ?>
				<span class="cb-pricebar-finish"><?php echo $this->getFinishButtonsHtml('cb-btn-primary', 'cb-btn', 'cb-btn-outline');?></span>
			<?php } ?>

			<?php if ($this->showButtonNavigation && $this->showNextButton) { ?>
				<a rel="next" class="cb-btn cb-btn-primary cb-pricebar-next <?php echo $this->nextButtonClasses;?>" data-page-id="<?php echo intval($this->nextPage->id);?>" href="<?php echo $this->nextPage->url;?>"><?php echo hsc(KText::_('Next'));?></a>
			<?php } ?>

		</div>

	</div>
</div>
