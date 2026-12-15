<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewProduct */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (ConfigboxPermissionHelper::canQuickEdit()) echo ConfigboxQuickeditHelper::renderProductPageButtons($this->product);?>

	<div class="product-hero">

		<?php if ($this->productMedia) { ?>
			<div class="wrapper-product-image product-hero-media"><?php echo $this->productMedia;?></div>
		<?php } ?>

		<div class="product-hero-info">

			<h1 class="page-title"><?php echo hsc($this->product->title);?></h1>

			<?php if ($this->showPricing) { ?>

				<div class="wrapper-pricing">

					<?php if ($this->product->wasPrice != 0) { ?>
						<span class="list-was-price"> <?php echo cbprice($this->product->wasPrice);?></span>
					<?php } ?>

					<?php if ($this->product->custom_price_text) { ?>
						<span class="list-product-price"><?php echo hsc($this->product->custom_price_text);?></span>
					<?php } ?>

					<?php if ($this->product->custom_price_text == '' && $this->product->price != 0) { ?>
						<span class="list-product-price"><?php echo cbprice($this->product->price);?> <?php echo hsc(($this->product->use_recurring_pricing) ? $this->product->priceLabel : '');?></span>
					<?php } ?>
					<?php if ($this->product->custom_price_text == '' && $this->product->price == 0 && ($cardPriceText = ConfigboxStorefrontCatalogHelper::getCardPriceText($this->product)) !== '') { ?>
						<span class="list-product-price list-product-price-note"><?php echo hsc($cardPriceText);?></span>
					<?php } ?>

					<?php if ($this->product->wasPriceRecurring != 0) { ?>
						<span class="list-was-price-recurring"> <?php echo cbprice($this->product->wasPriceRecurring);?></span>
					<?php } ?>

					<?php if ($this->product->custom_price_text_recurring) { ?>
						<span class="list-product-price-recurring"><?php echo hsc($this->product->custom_price_text_recurring);?></span>
					<?php } ?>

					<?php if ($this->product->custom_price_text_recurring == '' && $this->product->priceRecurring != 0) { ?>
						<span class="list-product-price-recurring"><?php echo cbprice($this->product->priceRecurring);?> <?php echo hsc($this->product->priceLabelRecurring);?></span>
					<?php } ?>

				</div>

			<?php } elseif ($this->showPricesOnRequest) { ?>

				<div class="wrapper-pricing">
					<span class="list-product-price-note cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></span>
				</div>

			<?php } ?>

			<?php if ($this->product->description) { ?>
				<div class="product-short-description"><?php echo $this->product->description;?></div>
			<?php } ?>

			<div class="wrapper-buttons">
				<?php if ($this->product->isConfigurable) { ?>
					<a class="btn btn-primary link-configure" href="<?php echo $this->urlConfiguratorPage;?>"><?php echo KText::sprintf('Configure %s',hsc($this->product->title));?></a>
				<?php } ?>

				<?php if ($this->product->show_buy_button) { ?>
					<a rel="nofollow" class="btn btn-primary link-buy trigger-ga-track-add-to-cart" href="<?php echo $this->urlAddToCart;?>"><?php echo KText::_('Buy');?></a>
				<?php } ?>
			</div>

		</div>

	</div>

	<?php if ($this->product->longdescription) { ?>
		<div class="product-description"><?php echo $this->product->longdescription;?></div>
	<?php } ?>

	<?php if ($this->showProductDetailPanes) { ?>
		<div class="product-detail-panes-wrapper"><?php echo $this->productDetailPanes; ?></div>
	<?php } ?>


	<?php if ($this->structuredData) { ?>
		<script type="application/ld+json"><?php echo $this->structuredData;?></script>
	<?php } ?>

	<?php if ($this->useGaEnhancedTracking) $this->renderView('metadata'); ?>

</div>